<?php

declare(strict_types=1);

namespace Sritterkh\Conformance;

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\SimpleCache\CacheInterface;
use Sritterkh\Jose\Algorithm\SignatureAlgorithm;
use Sritterkh\Jose\WebToken\WebTokenJoseProvider;
use Sritterkh\Jose\WebToken\WebTokenKeyGenerator;
use Sritterkh\OAuth\ClientAuth\AutomaticClientAuthentication;
use Sritterkh\OAuth\ClientAuth\PrivateKeyJwt;
use Sritterkh\OAuth\Credential\KeyReference;
use Sritterkh\OAuth\Credential\SecretReference;
use Sritterkh\OAuth\Dpop\Dpop;
use Sritterkh\OAuth\Http\Environment;
use Sritterkh\OAuth\Http\SystemClock;
use Sritterkh\OAuth\Jar\CacheRequestObjectPublisher;
use Sritterkh\OAuth\Jar\Jar;
use Sritterkh\OAuth\Jwks\KeySetProvider;
use Sritterkh\OAuth\Jwks\RemoteKeySetProvider;
use Sritterkh\OAuth\Metadata\DiscoveryMode;
use Sritterkh\OAuth\Profile\Profiles;
use Sritterkh\OAuth\Registration\ClientRegistration;
use Sritterkh\OAuth\Registration\RegisteredClient;
use Sritterkh\OpenIdConnect\Claims\ClaimSourceResolver;
use Sritterkh\OpenIdConnect\Configuration\RelyingPartyConfiguration;
use Sritterkh\OpenIdConnect\Registration\RegistrationMetadata;
use Sritterkh\OpenIdConnect\RelyingParty;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Psr16Cache;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The relying party under test, configured exactly as an application would configure it: defaults everywhere,
 * only issuer, client and URIs are set. The registered client data are the same for every test plan.
 */
final class RelyingParties
{
    public const CLIENT_ID = 'php-oauth-oidc';
    public const CLIENT_SECRET = 'conformance-secret-with-more-than-32-bytes-of-entropy';
    public const ORIGIN = 'https://rp.example';
    public const REDIRECT_URI = self::ORIGIN . '/callback';
    public const POST_LOGOUT_REDIRECT_URI = self::ORIGIN . '/logged-out';
    /** Served by public/index.php inside the Docker network; the suite posts logout tokens there. */
    public const BACKCHANNEL_LOGOUT_URI = 'http://rp:8080/backchannel-logout';
    public const FRONTCHANNEL_LOGOUT_URI = self::ORIGIN . '/frontchannel-logout';
    public const INITIATE_LOGIN_URI = self::ORIGIN . '/initiate-login';
    /** Served by public/index.php behind the TLS endpoint of the container; the suite fetches request objects there. */
    public const REQUEST_OBJECT_BASE_URL = 'https://rp/request-objects/';

    private const VAR = __DIR__ . '/../var';

    /**
     * @param bool                  $fetchUserInfo false for modules that end before the UserInfo request
     * @param RegisteredClient|null $client        a dynamically registered client instead of the static one
     * @param Jar|null              $jar           request objects (RFC 9101)
     */
    public static function create(string $issuer, CacheInterface $cache = new Psr16Cache(new ArrayAdapter()), bool $fetchUserInfo = true, ?RegisteredClient $client = null, ?Jar $jar = null): RelyingParty
    {
        $environment = self::environment($cache);
        $rp = RelyingParty::create(self::configuration($issuer, $fetchUserInfo, $client, $jar), $environment);

        // Aggregated and distributed claims are only used from explicitly trusted claims providers; here the provider
        // under test is its own claims provider.
        return $rp->withClaimSourceResolver(new class ($rp, $environment) implements ClaimSourceResolver {
            public function __construct(private readonly RelyingParty $rp, private readonly Environment $environment) {}

            public function keysFor(string $issuer): ?KeySetProvider
            {
                $jwksUri = $this->rp->providerMetadata()->jwksUri();

                return $issuer === $this->rp->providerMetadata()->issuer() && $jwksUri !== null ? new RemoteKeySetProvider($jwksUri, $this->environment) : null;
            }
        });
    }

    /**
     * Registers a client dynamically (OpenID Connect Dynamic Client Registration 1.0) with the metadata derived
     * from the configuration.
     *
     * @param array<string, mixed> $extra further client metadata
     */
    public static function register(string $issuer, array $extra = [], ?Jar $jar = null): RegisteredClient
    {
        $jwks = $jar?->key === null ? null : self::environment()->keys->keys($jar->key)->toPublic()->toArray();
        $metadata = RegistrationMetadata::fromConfiguration(self::configuration($issuer, jar: $jar), $jwks, ['client_name' => 'sritterkh/openid-connect conformance', ...$extra]);

        return ClientRegistration::forIssuer($issuer, self::environment(new Psr16Cache(new ArrayAdapter())), DiscoveryMode::OpenIdConnect)->register($metadata);
    }

    public static function environment(CacheInterface $cache = new Psr16Cache(new ArrayAdapter())): Environment
    {
        $psr17 = new Psr17Factory();

        return new Environment(
            httpClient: new Psr18Client(self::http(), $psr17, $psr17),
            requestFactory: $psr17,
            streamFactory: $psr17,
            cache: $cache,
            jose: new WebTokenJoseProvider(),
        );
    }

    /**
     * A FAPI 2.0 client: private_key_jwt with an ES256 key, DPoP-bound tokens, PAR (FAPI 2.0 Security Profile).
     */
    public static function fapi(string $issuer, CacheInterface $cache = new Psr16Cache(new ArrayAdapter())): RelyingParty
    {
        $configuration = RelyingPartyConfiguration::builder('conformance-fapi')
            ->issuer($issuer)
            ->clientId(self::CLIENT_ID)
            ->clientAuthentication(new PrivateKeyJwt(self::fapiKey()))
            ->redirectUri(self::REDIRECT_URI)
            ->profile(Profiles::fapi2Security())
            ->enable(Dpop::create())
            ->build();

        return RelyingParty::create($configuration, self::environment($cache));
    }

    /**
     * The public key of the FAPI client for the plan configuration.
     *
     * @return array{keys: list<array<string, mixed>>}
     */
    public static function fapiJwks(): array
    {
        /** @var array{keys: list<array<string, mixed>>} */
        return self::environment()->keys->keys(self::fapiKey())->toPublic()->toArray();
    }

    private static function fapiKey(): KeyReference
    {
        $file = self::VAR . '/fapi-client-key.json';
        if (!is_file($file)) {
            is_dir(self::VAR) || mkdir(self::VAR, 0o777, true);
            file_put_contents($file, json_encode(new WebTokenKeyGenerator()->generateSigningKey(SignatureAlgorithm::ES256, 'fapi-client')->toArray(), \JSON_THROW_ON_ERROR));
        }

        return KeyReference::file($file);
    }

    /**
     * Request objects by reference, signed with RS256 (required by the suite) or unsigned for the module that asks
     * for it.
     */
    public static function requestObjects(bool $unsigned = false): Jar
    {
        return $unsigned ? Jar::unsigned(self::publisher()) : Jar::byReference(self::publisher(), self::requestObjectKey(), SignatureAlgorithm::RS256);
    }

    /**
     * Shared by the runner and the web server (public/index.php), hence a filesystem cache.
     */
    public static function publisher(): CacheRequestObjectPublisher
    {
        return new CacheRequestObjectPublisher(new Psr16Cache(new FilesystemAdapter('request-objects', 600, self::VAR . '/cache')), self::REQUEST_OBJECT_BASE_URL, new SystemClock());
    }

    private static function requestObjectKey(): KeyReference
    {
        $file = self::VAR . '/request-object-key.json';
        if (!is_file($file)) {
            is_dir(self::VAR) || mkdir(self::VAR, 0o777, true);
            file_put_contents($file, json_encode(new WebTokenKeyGenerator()->generateSigningKey(SignatureAlgorithm::RS256, 'request-objects')->toArray(), \JSON_THROW_ON_ERROR));
        }

        return KeyReference::file($file);
    }

    private static function configuration(string $issuer, bool $fetchUserInfo = true, ?RegisteredClient $client = null, ?Jar $jar = null): RelyingPartyConfiguration
    {
        $builder = RelyingPartyConfiguration::builder('conformance')
            ->issuer($issuer)
            ->clientId($client->clientId ?? self::CLIENT_ID)
            ->clientAuthentication(new AutomaticClientAuthentication(SecretReference::plain($client === null ? self::CLIENT_SECRET : (string) $client->clientSecret)))
            ->redirectUri(self::REDIRECT_URI)
            ->postLogoutRedirectUri(self::POST_LOGOUT_REDIRECT_URI)
            ->scopes('profile', 'email', 'address', 'phone')
            // The registered "id_token_signed_response_alg" (default RS256, OpenID Connect Dynamic Client Registration
            // 1.0, section 2); also binds logout tokens to it.
            ->idTokenSigningAlgorithm(SignatureAlgorithm::RS256)
            ->fetchUserInfo($fetchUserInfo);
        if ($jar !== null) {
            $builder->enable($jar);
        }

        return $builder->build();
    }

    /**
     * The suite serves a self-signed certificate for "localhost" without subject alternative names under the host
     * name "localhost.emobix.co.uk", so certificate verification is switched off. Only acceptable in this harness:
     * applications must never do this.
     */
    public static function http(): HttpClientInterface
    {
        return HttpClient::create(['timeout' => 20, 'verify_peer' => false, 'verify_host' => false]);
    }

    /**
     * The static client registration the suite expects in the plan configuration.
     *
     * @return array<string, string>
     */
    public static function registration(): array
    {
        return [
            'client_id' => self::CLIENT_ID,
            'client_secret' => self::CLIENT_SECRET,
            'redirect_uri' => self::REDIRECT_URI,
            'post_logout_redirect_uri' => self::POST_LOGOUT_REDIRECT_URI,
        ];
    }
}
