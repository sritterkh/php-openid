<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuth\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Sritterkh\OAuthTestKit\Provider\FakeOpenIdProvider;
use Sritterkh\OidcAuth\Http\BackendLoginEndpoint;
use Sritterkh\OidcAuth\Http\CookieTransactionStore;
use Sritterkh\OidcAuth\Http\FrontendAccountEndpoint;
use Sritterkh\OidcAuth\Http\FrontendLoginEndpoint;
use Sritterkh\OidcAuth\Http\LogoutChannels;
use Sritterkh\OidcAuth\Http\LogoutCookie;
use Sritterkh\OidcAuth\Http\SessionGuard;
use Sritterkh\OidcAuth\Session\AuthenticationState;
use Sritterkh\OidcAuth\Session\SessionRegistry;
use Sritterkh\OidcAuth\Session\SessionStore;
use Sritterkh\OidcAuth\Tests\Functional\Fixtures\Extensions\OidcauthTest\TestProvider;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(LogoutChannels::class)]
#[CoversClass(LogoutCookie::class)]
#[CoversClass(SessionGuard::class)]
#[CoversClass(SessionRegistry::class)]
#[CoversClass(SessionStore::class)]
#[CoversClass(AuthenticationState::class)]
#[CoversClass(FrontendLoginEndpoint::class)]
#[CoversClass(FrontendAccountEndpoint::class)]
#[CoversClass(BackendLoginEndpoint::class)]
final class LogoutTest extends FunctionalTestCase
{
    use BackendRequestTrait;

    private const BASE = 'https://website.test';

    protected array $testExtensionsToLoad = [
        __DIR__ . '/../..',
        __DIR__ . '/Fixtures/Extensions/oidcauth_test',
    ];

    protected array $coreExtensionsToLoad = ['frontend', 'fluid'];

    private FakeOpenIdProvider $provider;

    protected function setUp(): void
    {
        $this->configurationToUseInTestInstance = [
            'EXTENSIONS' => ['oidcauth' => ['providersFile' => __DIR__ . '/Fixtures/providers.yaml']],
        ];
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/content.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/be_groups.csv');
        $directory = $this->instancePath . '/typo3conf/sites/website';
        if (!is_dir($directory)) {
            mkdir($directory, 0o777, true);
        }
        file_put_contents($directory . '/config.yaml', \Symfony\Component\Yaml\Yaml::dump([
            'rootPageId' => 1,
            'base' => self::BASE . '/',
            'dependencies' => ['oidcauth-test/page'],
            'settings' => ['oidcauth' => ['frontend' => ['providers' => ['company']]]],
            'languages' => [['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/']],
        ], 10));
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->get(CacheManager::class)->getCache('oidcauth')->flush();

        $this->provider = TestProvider::reset()
            ->registerClient('typo3', 'a-client-secret-with-at-least-32-bytes!', [self::BASE . '/_oidcauth/company/callback', self::BASE . '/typo3/oidcauth/staff/callback'])
            ->allowPostLogoutRedirect('typo3', self::BASE . '/_oidcauth/company/logged-out')
            ->addUser('alice', ['preferred_username' => 'alice']);
    }

    #[Test]
    public function logoutEndsTheSessionHereAndAtTheProvider(): void
    {
        $session = $this->frontendLogin();
        self::assertStringContainsString('class="oidcauth-logout"', $this->page($session));

        $response = $this->frontend('/_oidcauth/company/logout?return_url=/bye', $session);
        self::assertSame(303, $response->getStatusCode());
        self::assertStringStartsWith('https://op.test/logout?client_id=typo3&post_logout_redirect_uri=' . rawurlencode(self::BASE . '/_oidcauth/company/logged-out'), $response->getHeaderLine('Location'));
        self::assertStringContainsString('id_token_hint=', $response->getHeaderLine('Location'));
        self::assertSame(1, preg_match('/oidcauth_logout=([^;]+)/', $response->getHeaderLine('Set-Cookie'), $cookie));
        self::assertStringNotContainsString('class="oidcauth-logout"', $this->page($session), 'the local session has ended');

        $return = $this->provider->endSession($response->getHeaderLine('Location'));
        self::assertIsString($return);
        $response = $this->frontend($return, [LogoutCookie::COOKIE => $cookie[1]]);
        self::assertSame('/bye', $response->getHeaderLine('Location'));
        self::assertStringContainsString('oidcauth_logout=; Max-Age=0', $response->getHeaderLine('Set-Cookie'));

        self::assertSame(self::BASE . '/', $this->frontend(self::BASE . '/_oidcauth/company/logged-out?state=forged', [LogoutCookie::COOKIE => $cookie[1]])->getHeaderLine('Location'), 'unknown states return to the site');
        self::assertSame(self::BASE . '/', $this->frontend('/_oidcauth/company/logged-out')->getHeaderLine('Location'));
    }

    #[Test]
    public function logoutWithoutOpenIdConnectSessionJustReturns(): void
    {
        self::assertSame('/bye', $this->frontend('/_oidcauth/company/logout?return_url=/bye')->getHeaderLine('Location'));
    }

    #[Test]
    public function backChannelLogoutEndsFrontendSessions(): void
    {
        $session = $this->frontendLogin();

        $response = $this->frontend('/_oidcauth/company/backchannel-logout', [], ['logout_token' => $this->provider->logoutToken('typo3', 'alice', 'sid-alice')]);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));

        $response = $this->frontend('/', $session);
        self::assertSame(303, $response->getStatusCode(), 'the guard ends the revoked session');
        self::assertStringNotContainsString('class="oidcauth-logout"', $this->page($session));
        self::assertSame([], $this->rows(SessionRegistry::TABLE));
    }

    #[Test]
    public function invalidBackChannelLogoutsChangeNothing(): void
    {
        $session = $this->frontendLogin();

        $response = $this->frontend('/_oidcauth/company/backchannel-logout', [], ['logout_token' => $this->provider->logoutToken('other-client', 'alice')]);
        self::assertSame(400, $response->getStatusCode());
        self::assertStringContainsString('invalid_request', (string) $response->getBody());
        self::assertStringContainsString('class="oidcauth-logout"', $this->page($session));
    }

    #[Test]
    public function frontChannelLogoutEndsSessionsOfTheProviderSession(): void
    {
        $session = $this->frontendLogin();

        self::assertSame(400, $this->frontend('/_oidcauth/company/frontchannel-logout?iss=' . rawurlencode('https://other.test') . '&sid=sid-alice')->getStatusCode());
        self::assertStringContainsString('class="oidcauth-logout"', $this->page($session));

        $response = $this->frontend('/_oidcauth/company/frontchannel-logout?iss=' . rawurlencode('https://op.test') . '&sid=sid-alice');
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('no-cache, no-store', $response->getHeaderLine('Cache-Control'));
        self::assertStringNotContainsString('class="oidcauth-logout"', $this->page($session));
    }

    #[Test]
    public function backChannelLogoutEndsBackendSessions(): void
    {
        $response = $this->executeBackendRequest(self::BASE . '/typo3/oidcauth/staff/login');
        self::assertSame(1, preg_match('/oidcauth_tx=([^;]+)/', $response->getHeaderLine('Set-Cookie'), $transaction));
        $response = $this->executeBackendRequest($this->provider->authorize($response->getHeaderLine('Location'), 'alice'), [CookieTransactionStore::COOKIE => $transaction[1]]);
        self::assertSame(1, preg_match('/be_typo_user=([^;]+)/', $response->getHeaderLine('Set-Cookie'), $session));
        $cookies = ['be_typo_user' => $session[1]];
        self::assertSame(200, $this->executeBackendRequest(self::BASE . '/typo3/oidcauth-test/links', $cookies)->getStatusCode());

        $response = $this->executeBackendRequest(self::BASE . '/typo3/oidcauth/staff/backchannel-logout', [], 'POST', ['logout_token' => $this->provider->logoutToken('typo3', 'alice')]);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(400, $this->executeBackendRequest(self::BASE . '/typo3/oidcauth/staff/frontchannel-logout')->getStatusCode(), 'iss and sid are required');

        $response = $this->executeBackendRequest(self::BASE . '/typo3/oidcauth-test/links', $cookies);
        self::assertSame(303, $response->getStatusCode());
        self::assertStringContainsString('/typo3/login', $response->getHeaderLine('Location'));
    }

    /**
     * @return array<string, string>
     */
    private function frontendLogin(): array
    {
        $response = $this->frontend('/_oidcauth/company/login');
        self::assertSame(1, preg_match('/oidcauth_tx=([^;]+)/', $response->getHeaderLine('Set-Cookie'), $transaction));
        $response = $this->frontend($this->provider->authorize($response->getHeaderLine('Location'), 'alice'), [CookieTransactionStore::COOKIE => $transaction[1]]);
        self::assertSame(1, preg_match('/fe_typo_user=([^;]+)/', $response->getHeaderLine('Set-Cookie'), $session));
        self::assertCount(1, $this->rows(SessionRegistry::TABLE));

        return ['fe_typo_user' => $session[1]];
    }

    /**
     * @param array<string, string> $cookies
     */
    private function page(array $cookies): string
    {
        return (string) $this->frontend('/', $cookies)->getBody();
    }

    /**
     * @param array<string, string>      $cookies
     * @param array<string, string>|null $body
     */
    private function frontend(string $url, array $cookies = [], ?array $body = null): ResponseInterface
    {
        $request = new InternalRequest(str_starts_with($url, 'http') ? $url : self::BASE . $url);
        $request = $request->withCookieParams($cookies);
        if ($body !== null) {
            $request = $request->withMethod('POST')->withParsedBody($body);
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

        return $queryBuilder->select('*')->from($table)->executeQuery()->fetchAllAssociative();
    }
}
