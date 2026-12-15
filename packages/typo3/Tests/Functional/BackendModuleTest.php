<?php

declare(strict_types=1);

namespace Authwerk\Typo3\Tests\Functional;

use Authwerk\OAuth\Credential\SecretReference;
use Authwerk\TestKit\Provider\FakeOpenIdProvider;
use Authwerk\Typo3\Backend\ProviderAssessment;
use Authwerk\Typo3\Backend\ProviderPreset;
use Authwerk\Typo3\Backend\ProviderPresets;
use Authwerk\Typo3\Backend\RedirectUris;
use Authwerk\Typo3\Command\AssessCommand;
use Authwerk\Typo3\Configuration\ProviderRepository;
use Authwerk\Typo3\Controller\ProviderModuleController;
use Authwerk\Typo3\Environment\Typo3KeyProvider;
use Authwerk\Typo3\Hooks\EncryptSecretsOnSave;
use Authwerk\Typo3\Http\CookieTransactionStore;
use Authwerk\Typo3\Tests\Functional\Fixtures\Extensions\AuthwerkTest\TestProvider;
use OpenSSLAsymmetricKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(ProviderModuleController::class)]
#[CoversClass(ProviderPresets::class)]
#[CoversClass(ProviderPreset::class)]
#[CoversClass(ProviderAssessment::class)]
#[CoversClass(RedirectUris::class)]
#[CoversClass(AssessCommand::class)]
#[CoversClass(EncryptSecretsOnSave::class)]
#[CoversClass(Typo3KeyProvider::class)]
final class BackendModuleTest extends FunctionalTestCase
{
    use BackendRequestTrait;

    private const BASE = 'https://website.test';

    protected array $testExtensionsToLoad = [
        __DIR__ . '/../..',
        __DIR__ . '/Fixtures/Extensions/authwerk_test',
    ];

    protected array $coreExtensionsToLoad = ['frontend', 'fluid'];

    private FakeOpenIdProvider $provider;

    protected function setUp(): void
    {
        $this->configurationToUseInTestInstance = [
            'EXTENSIONS' => ['authwerk' => ['providersFile' => __DIR__ . '/Fixtures/providers.yaml', 'backendPasswordLogin' => 'allowed']],
        ];
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/be_groups.csv');
        $directory = $this->instancePath . '/typo3conf/sites/website';
        if (!is_dir($directory)) {
            mkdir($directory, 0o777, true);
        }
        file_put_contents($directory . '/config.yaml', \Symfony\Component\Yaml\Yaml::dump([
            'rootPageId' => 1,
            'base' => self::BASE . '/',
            'dependencies' => ['authwerk/frontend'],
            'languages' => [['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/']],
        ], 10));
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->get(CacheManager::class)->getCache('authwerk')->flush();

        $this->provider = TestProvider::reset()
            ->registerClient('typo3', 'a-client-secret-with-at-least-32-bytes!', [self::BASE . '/typo3/authwerk/staff/callback'])
            ->addUser('bob', ['preferred_username' => 'bob']);
    }

    #[Test]
    public function theModuleListsProvidersPresetsAndAssessments(): void
    {
        $module = $this->administratorModuleUrls();

        $html = $this->page($module['index']);
        self::assertStringContainsString('id="authwerk-bareid"', $html, 'the Bare.ID promotion is shown');
        self::assertStringContainsString('data-authwerk-provider="company"', $html);
        self::assertStringContainsString('data-authwerk-provider="kc"', $html);
        self::assertStringContainsString('YAML (read-only)', $html);
        self::assertStringNotContainsString('Risk of being locked out', $html);

        $html = $this->page($module['new']);
        foreach (['bare_id', 'keycloak', 'entra_id', 'adfs', 'google', 'generic'] as $preset) {
            self::assertStringContainsString('data-authwerk-preset="' . $preset . '"', $html);
        }
        self::assertStringContainsString('authwerk-preset-featured', $html);
        self::assertStringContainsString('defVals%5Btx_authwerk_provider%5D%5Bprovider_type%5D=bare_id', $html);
        self::assertStringContainsString('https://login.microsoftonline.com/&lt;tenant-id&gt;/v2.0', $html);

        $html = $this->page($module['show']);
        self::assertStringContainsString('<code>' . self::BASE . '/_authwerk/company/callback</code>', $html);
        self::assertStringContainsString('<code>' . self::BASE . '/typo3/authwerk/company/callback</code>', $html);
        self::assertMatchesRegularExpression('/id="authwerk-grade" class="badge badge-\w+">Grade: [A-F]</', $html);
        self::assertStringContainsString('id="authwerk-negotiated"', $html);
        self::assertStringContainsString('id="authwerk-findings"', $html);

        $html = $this->page($module['broken']);
        self::assertStringContainsString('id="authwerk-connection-error"', $html);
    }

    #[Test]
    public function theBareIdSectionCanBeHidden(): void
    {
        $module = $this->administratorModuleUrls();
        $this->additionalConfiguration(['showBareIdPromotion' => '0']);

        try {
            $html = $this->page($module['index']);
            self::assertStringNotContainsString('id="authwerk-bareid"', $html);
            self::assertStringContainsString('data-authwerk-provider="company"', $html);
        } finally {
            $this->additionalConfiguration([]);
        }
    }

    #[Test]
    public function theModuleWarnsAboutTheRiskOfBeingLockedOut(): void
    {
        $module = $this->administratorModuleUrls();
        $this->additionalConfiguration(['providersFile' => __DIR__ . '/Fixtures/frontend-only.yaml', 'backendPasswordLogin' => 'groups']);
        file_put_contents(__DIR__ . '/Fixtures/frontend-only.yaml', "providers: {}\n");

        try {
            self::assertStringContainsString('Risk of being locked out', $this->page($module['index']));
        } finally {
            unlink(__DIR__ . '/Fixtures/frontend-only.yaml');
            $this->additionalConfiguration([]);
        }
    }

    #[Test]
    public function secretsAndInlineKeysAreEncryptedOnSave(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/be_users.csv');
        $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');

        $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        self::assertInstanceOf(OpenSSLAsymmetricKey::class, $key);
        self::assertTrue(openssl_pkey_export($key, $pem));
        self::assertIsString($pem);

        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start([
            'tx_authwerk_provider' => [
                'NEW1' => ['pid' => 0, 'identifier' => 'rec', 'title' => 'Record', 'issuer' => 'https://op.test', 'client_id' => 'typo3', 'authentication_method' => 'client_secret_basic', 'client_secret' => 'a-client-secret-with-at-least-32-bytes!'],
                'NEW2' => ['pid' => 0, 'identifier' => 'keyed', 'title' => 'Keyed', 'issuer' => 'https://op.test', 'client_id' => 'typo3', 'authentication_method' => 'private_key_jwt', 'client_key' => $pem],
                'NEW3' => ['pid' => 0, 'identifier' => 'envref', 'title' => 'Env', 'issuer' => 'https://op.test', 'client_id' => 'typo3', 'client_secret' => 'env://OIDC_SECRET'],
            ],
        ], []);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);

        $rows = $this->get(ConnectionPool::class)->getConnectionForTable('tx_authwerk_provider')->select(['identifier', 'client_secret', 'client_key'], 'tx_authwerk_provider')->fetchAllAssociative();
        $byIdentifier = array_column($rows, null, 'identifier');
        self::assertIsString($byIdentifier['rec']['client_secret']);
        self::assertStringStartsWith('typo3-encrypted://', $byIdentifier['rec']['client_secret']);
        self::assertIsString($byIdentifier['keyed']['client_key']);
        self::assertStringStartsWith('typo3-encrypted://', $byIdentifier['keyed']['client_key']);
        self::assertSame('env://OIDC_SECRET', $byIdentifier['envref']['client_secret']);

        $keys = $this->get(Typo3KeyProvider::class);
        self::assertSame('a-client-secret-with-at-least-32-bytes!', $keys->secret(SecretReference::fromString($byIdentifier['rec']['client_secret'])));
        self::assertCount(1, $keys->keys(\Authwerk\OAuth\Credential\KeyReference::fromString($byIdentifier['keyed']['client_key'])));

        $repository = $this->get(ProviderRepository::class);
        $repository->reset();
        self::assertNotNull($repository->find('keyed'));
        self::assertSame([], array_intersect(['rec', 'keyed', 'envref'], array_keys($repository->errors())));
    }

    #[Test]
    public function theCommandAssessesProvidersForPipelines(): void
    {
        $tester = new CommandTester($this->get(AssessCommand::class));

        self::assertSame(Command::FAILURE, $tester->execute([]), 'the unreachable provider fails');
        self::assertMatchesRegularExpression('/staff\s+[A-F] \(\d+\)/', $tester->getDisplay(), 'backend-only providers are assessed');
        self::assertStringContainsString('connection failed', $tester->getDisplay());
        self::assertMatchesRegularExpression('/company\s+\|?\s*[A-F] \(\d+\)/', $tester->getDisplay());

        self::assertSame(Command::SUCCESS, $tester->execute(['provider' => ['company'], '--details' => true]));
        self::assertSame(Command::FAILURE, $tester->execute(['provider' => ['company'], '--min-grade' => 'A']), 'graded B by the test provider');
        self::assertSame(Command::INVALID, $tester->execute(['--min-grade' => 'Z']));
    }

    /**
     * Logs in through OpenID Connect, grants administrator rights and returns module URLs with valid tokens.
     *
     * @return array<string, string>
     */
    private function administratorModuleUrls(): array
    {
        $response = $this->executeBackendRequest(self::BASE . '/typo3/authwerk/staff/login');
        self::assertSame(1, preg_match('/authwerk_tx=([^;]+)/', $response->getHeaderLine('Set-Cookie'), $transaction));
        $response = $this->executeBackendRequest($this->provider->authorize($response->getHeaderLine('Location'), 'bob'), [CookieTransactionStore::COOKIE => $transaction[1]]);
        self::assertSame(1, preg_match('/be_typo_user=([^;]+)/', $response->getHeaderLine('Set-Cookie'), $session));
        $this->get(ConnectionPool::class)->getConnectionForTable('be_users')->update('be_users', ['admin' => 1], ['username' => 'bob']);
        $this->cookies = ['be_typo_user' => $session[1]];

        $data = json_decode((string) $this->executeBackendRequest(self::BASE . '/typo3/authwerk-test/links', $this->cookies)->getBody(), true);
        self::assertIsArray($data);
        self::assertIsArray($data['module']);

        /** @var array<string, string> */
        return $data['module'];
    }

    /** @var array<string, string> */
    private array $cookies = [];

    /**
     * Overrides extension settings for the following requests (an empty array removes the overrides).
     *
     * @param array<string, string> $settings
     */
    private function additionalConfiguration(array $settings): void
    {
        $file = $this->instancePath . '/typo3conf/system/additional.php';
        $code = "<?php\n";
        foreach ($settings as $name => $value) {
            $code .= '$GLOBALS[\'TYPO3_CONF_VARS\'][\'EXTENSIONS\'][\'authwerk\'][' . var_export($name, true) . '] = ' . var_export($value, true) . ";\n";
        }
        file_put_contents($file, $code);
    }

    private function page(string $path): string
    {
        $response = $this->executeBackendRequest(self::BASE . $path, $this->cookies);
        self::assertSame(200, $response->getStatusCode(), $response->getHeaderLine('Location'));

        return (string) $response->getBody();
    }
}
