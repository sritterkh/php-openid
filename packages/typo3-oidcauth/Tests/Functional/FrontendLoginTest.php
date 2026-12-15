<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuth\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Sritterkh\OAuthTestKit\Provider\FakeOpenIdProvider;
use Sritterkh\OidcAuth\Authentication\OidcAuthAuthenticationService;
use Sritterkh\OidcAuth\Authentication\ProvideLoginRequestToken;
use Sritterkh\OidcAuth\Http\CookieTransactionStore;
use Sritterkh\OidcAuth\Http\FrontendLoginCompletion;
use Sritterkh\OidcAuth\Http\FrontendLoginEndpoint;
use Sritterkh\OidcAuth\Http\LoginRequest;
use Sritterkh\OidcAuth\Http\ReturnUrl;
use Sritterkh\OidcAuth\Provisioning\IdentityRepository;
use Sritterkh\OidcAuth\Provisioning\RecordValue;
use Sritterkh\OidcAuth\Provisioning\UserProvisioner;
use Sritterkh\OidcAuth\Tests\Functional\Fixtures\Extensions\OidcauthTest\TestProvider;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(FrontendLoginEndpoint::class)]
#[CoversClass(FrontendLoginCompletion::class)]
#[CoversClass(CookieTransactionStore::class)]
#[CoversClass(LoginRequest::class)]
#[CoversClass(ReturnUrl::class)]
#[CoversClass(OidcAuthAuthenticationService::class)]
#[CoversClass(ProvideLoginRequestToken::class)]
#[CoversClass(UserProvisioner::class)]
#[CoversClass(IdentityRepository::class)]
#[CoversClass(RecordValue::class)]
final class FrontendLoginTest extends FunctionalTestCase
{
    private const BASE = 'https://website.test';

    /** Paths work in the monorepository, where the root package replaces sritterkh/typo3-oidcauth, and in the split. */
    protected array $testExtensionsToLoad = [
        __DIR__ . '/../..',
        __DIR__ . '/Fixtures/Extensions/oidcauth_test',
    ];

    protected array $coreExtensionsToLoad = ['frontend'];

    private FakeOpenIdProvider $provider;

    protected function setUp(): void
    {
        $this->configurationToUseInTestInstance = [
            'EXTENSIONS' => ['oidcauth' => ['providersFile' => __DIR__ . '/Fixtures/providers.yaml']],
        ];
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/pages.csv');
        $this->writeSiteConfiguration(['company', 'linkonly', 'byemail', 'synced', 'backendonly']);
        // Every test has its own provider with fresh keys; metadata and keys cached by earlier tests must not be used.
        $this->get(CacheManager::class)->getCache('oidcauth')->flush();

        $this->provider = TestProvider::reset()
            ->registerClient('typo3', 'a-client-secret-with-at-least-32-bytes!', [
                self::BASE . '/_oidcauth/company/callback',
                self::BASE . '/_oidcauth/linkonly/callback',
                self::BASE . '/_oidcauth/byemail/callback',
                self::BASE . '/_oidcauth/synced/callback',
            ])
            ->addUser('alice', [
                'email' => 'alice@example.org',
                'email_verified' => true,
                'given_name' => 'Alice',
                'family_name' => 'Example',
                'preferred_username' => 'alice',
                'groups' => ['members'],
            ]);
    }

    #[Test]
    public function aFirstLoginCreatesAndLogsInTheUser(): void
    {
        $response = $this->login('company', '/welcome');

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/welcome', $response->getHeaderLine('Location'));
        self::assertStringContainsString('fe_typo_user=', $response->getHeaderLine('Set-Cookie'));
        self::assertStringContainsString(CookieTransactionStore::COOKIE . '=; Max-Age=0', $response->getHeaderLine('Set-Cookie'), 'the transaction is consumed');

        $users = $this->rows('fe_users');
        self::assertCount(1, $users);
        self::assertSame('alice', $users[0]['username']);
        self::assertSame('alice@example.org', $users[0]['email']);
        self::assertSame('Alice', $users[0]['first_name']);
        self::assertSame(2, RecordValue::int($users[0], 'pid'));
        self::assertSame('1,2', $users[0]['usergroup'], 'default group and mapped group');

        $identities = $this->rows(IdentityRepository::TABLE);
        self::assertCount(1, $identities);
        self::assertSame('https://op.test', $identities[0]['issuer']);
        self::assertSame('alice', $identities[0]['subject']);
        self::assertSame(RecordValue::int($users[0], 'uid'), RecordValue::int($identities[0], 'user_uid'));
    }

    #[Test]
    public function laterLoginsReuseAndUpdateTheLinkedUser(): void
    {
        $this->login('company', '/');
        $this->provider->addUser('alice', ['email' => 'alice@new.example', 'email_verified' => true, 'preferred_username' => 'alice', 'groups' => []]);

        $response = $this->login('company', '/');

        self::assertSame(303, $response->getStatusCode());
        $users = $this->rows('fe_users');
        self::assertCount(1, $users);
        self::assertSame('alice@new.example', $users[0]['email']);
        self::assertSame('1,2', $users[0]['usergroup'], 'without group synchronisation, groups are only added');
    }

    #[Test]
    public function linkOnlyProvidersRefuseUnknownIdentities(): void
    {
        $response = $this->login('linkonly', '/account');

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/account?oidcauth_error=user_not_linked', $response->getHeaderLine('Location'));
        self::assertStringNotContainsString('fe_typo_user=', $response->getHeaderLine('Set-Cookie'));
        self::assertSame([], $this->rows('fe_users'));
    }

    #[Test]
    public function deniedLoginsReturnWithAnError(): void
    {
        [$authorizationUrl, $cookie] = $this->startLogin('company', '/account');

        $response = $this->request($this->provider->deny($authorizationUrl), $cookie);

        self::assertSame('/account?oidcauth_error=protocol.access_denied', $response->getHeaderLine('Location'));
        self::assertSame([], $this->rows('fe_users'));
    }

    #[Test]
    public function callbacksWithoutTheTransactionCookieAreRejected(): void
    {
        [$authorizationUrl] = $this->startLogin('company', '/account');

        $response = $this->request($this->provider->authorize($authorizationUrl));

        self::assertSame(self::BASE . '/?oidcauth_error=transaction.not_found', $response->getHeaderLine('Location'));
        self::assertSame([], $this->rows('fe_users'));
    }

    #[Test]
    public function foreignReturnUrlsAreReplacedByTheSiteBase(): void
    {
        $response = $this->login('company', 'https://attacker.example/');

        self::assertSame(self::BASE . '/', $response->getHeaderLine('Location'));
    }

    #[Test]
    public function providersNotAvailableForTheFrontendOrSiteAreNotFound(): void
    {
        self::assertSame(404, $this->request(self::BASE . '/_oidcauth/backendonly/login')->getStatusCode());
        self::assertSame(404, $this->request(self::BASE . '/_oidcauth/unknown/login')->getStatusCode());

        $this->writeSiteConfiguration(['linkonly']);
        self::assertSame(404, $this->request(self::BASE . '/_oidcauth/company/login')->getStatusCode());
    }

    #[Test]
    public function pushedAuthorizationRequestsAreUsedWhenSupported(): void
    {
        [$authorizationUrl] = $this->startLogin('company', '/');

        parse_str((string) parse_url($authorizationUrl, \PHP_URL_QUERY), $query);
        self::assertSame(['client_id', 'request_uri'], array_keys($query), 'the browser only sees the request URI');
    }

    #[Test]
    public function verifiedEmailsLinkExistingUsersOnlyWhenEnabled(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('fe_users')->insert('fe_users', ['pid' => 2, 'username' => 'existing', 'email' => 'alice@example.org', 'usergroup' => '1']);

        $response = $this->login('linkonly', '/');
        self::assertSame('/?oidcauth_error=user_not_linked', $response->getHeaderLine('Location'), 'linking by e-mail is off by default');

        $response = $this->login('byemail', '/');
        self::assertSame('/', $response->getHeaderLine('Location'));
        self::assertCount(1, $this->rows('fe_users'));
        self::assertSame(1, RecordValue::int($this->rows(IdentityRepository::TABLE)[0], 'user_uid'));
    }

    #[Test]
    public function unverifiedEmailsNeverLinkUsers(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('fe_users')->insert('fe_users', ['pid' => 2, 'username' => 'existing', 'email' => 'alice@example.org']);
        $this->provider->addUser('alice', ['email' => 'alice@example.org', 'email_verified' => false]);

        self::assertSame('/?oidcauth_error=user_not_linked', $this->login('byemail', '/')->getHeaderLine('Location'));
    }

    #[Test]
    public function disabledUsersCannotLogIn(): void
    {
        $this->login('company', '/');
        $this->get(ConnectionPool::class)->getConnectionForTable('fe_users')->update('fe_users', ['disable' => 1], ['username' => 'alice']);

        $response = $this->login('company', '/');

        self::assertSame('/?oidcauth_error=user_disabled', $response->getHeaderLine('Location'));
        self::assertStringNotContainsString('fe_typo_user=', $response->getHeaderLine('Set-Cookie'));
    }

    #[Test]
    public function deletedUsersAreProvisionedAgain(): void
    {
        $this->login('company', '/');
        $this->get(ConnectionPool::class)->getConnectionForTable('fe_users')->update('fe_users', ['deleted' => 1], ['username' => 'alice']);

        self::assertSame('/', $this->login('company', '/')->getHeaderLine('Location'));

        $users = $this->rows('fe_users');
        self::assertCount(2, $users);
        self::assertSame('alice-2', $users[1]['username'], 'usernames stay unique, deleted users included');
        self::assertSame(RecordValue::int($users[1], 'uid'), RecordValue::int($this->rows(IdentityRepository::TABLE)[0], 'user_uid'));
    }

    #[Test]
    public function groupSynchronisationRemovesGroupsNoLongerGranted(): void
    {
        $this->login('synced', '/');
        self::assertSame('1,2', $this->rows('fe_users')[0]['usergroup']);

        $this->provider->addUser('alice', ['preferred_username' => 'alice', 'groups' => []]);
        $this->login('synced', '/');

        self::assertSame('1', $this->rows('fe_users')[0]['usergroup'], 'manually assigned groups stay');
    }

    private function login(string $provider, string $returnUrl): ResponseInterface
    {
        [$authorizationUrl, $cookie] = $this->startLogin($provider, $returnUrl);

        return $this->request($this->provider->authorize($authorizationUrl, 'alice'), $cookie);
    }

    /**
     * @return array{string, string}
     */
    private function startLogin(string $provider, string $returnUrl): array
    {
        $response = $this->request(self::BASE . '/_oidcauth/' . $provider . '/login?return_url=' . rawurlencode($returnUrl));
        self::assertSame(303, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertMatchesRegularExpression('/oidcauth_tx=([^;]+); Max-Age=3600; Path=\/; HttpOnly; SameSite=Lax; Secure/', $response->getHeaderLine('Set-Cookie'));
        preg_match('/oidcauth_tx=([^;]+)/', $response->getHeaderLine('Set-Cookie'), $cookie);

        return [$response->getHeaderLine('Location'), $cookie[1]];
    }

    private function request(string $url, ?string $transactionCookie = null): ResponseInterface
    {
        $request = new InternalRequest($url);
        if ($transactionCookie !== null) {
            $request = $request->withCookieParams([CookieTransactionStore::COOKIE => $transactionCookie]);
        }

        return $this->executeFrontendSubRequest($request);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(string $table): array
    {
        $queryBuilder = $this->get(ConnectionPool::class)->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();

        return $queryBuilder->select('*')->from($table)->orderBy('uid')->executeQuery()->fetchAllAssociative();
    }

    /**
     * @param list<string> $providers
     */
    private function writeSiteConfiguration(array $providers): void
    {
        $directory = $this->instancePath . '/typo3conf/sites/website';
        if (!is_dir($directory)) {
            mkdir($directory, 0o777, true);
        }
        file_put_contents($directory . '/config.yaml', \Symfony\Component\Yaml\Yaml::dump([
            'rootPageId' => 1,
            'base' => self::BASE . '/',
            'dependencies' => ['oidcauth/frontend'],
            'settings' => ['oidcauth' => ['frontend' => ['providers' => $providers]]],
            'languages' => [['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/']],
        ], 10));
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->get(CacheManager::class)->getCache('runtime')->flush();
    }
}
