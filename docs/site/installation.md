# Installation and PSR services

The libraries implement the protocol and nothing else. HTTP, caching, time and logging come from your application,
through the PHP standard interfaces (PSR). This page lists what you need, what each service is used for, and how to
provide it with the common packages and frameworks. Every setup on this page was run against a Keycloak server.

!!! tip "Using a framework or CMS?"
    The integrations for [Symfony](examples/symfony.md), [Laravel](examples/laravel.md), [TYPO3](examples/typo3.md),
    [WordPress](examples/wordpress.md) and [Contao](examples/contao.md) set all of this up for you. Read on if you use
    the library directly, or want to know what happens underneath.

## Requirements

- PHP 8.4 or later with the extensions `openssl` and `json`. `sodium` is needed for EdDSA and X25519 keys, `gmp`
  speeds up elliptic curve operations considerably.
- A PSR-18 HTTP client with PSR-17 factories, a PSR-16 cache, and a way to turn the incoming request into a PSR-7
  server request. Your framework usually has all of them.

## Packages

| Package | When |
|---|---|
| `sritterkh/openid-connect` | you sign in users with an OpenID Provider (it includes `sritterkh/oauth-client`) |
| `sritterkh/oauth-client` | you only need OAuth 2.x: client credentials, device flow, token exchange, APIs |
| `sritterkh/jose-web-token` | always: the implementation of signatures and encryption (JOSE), based on `web-token/jwt-library` |
| `sritterkh/oauth-test-kit` | for your tests (`--dev`): an OpenID Provider in the same process, see [testing](guides/testing.md) |

Plus the PSR implementations of your choice. A complete set for an application without framework:

```bash
composer require sritterkh/openid-connect sritterkh/jose-web-token \
    symfony/http-client symfony/cache nyholm/psr7 nyholm/psr7-server
```

## The environment

All services are collected in one `Environment`. An application usually has one, shared by all clients; caches are
namespaced per client.

| Argument | Interface | Required | Used for |
|---|---|---|---|
| `httpClient` | PSR-18 `ClientInterface` | yes | discovery, keys, token, PAR, UserInfo, revocation and introspection requests |
| `requestFactory` | PSR-17 `RequestFactoryInterface` | yes | building these requests |
| `streamFactory` | PSR-17 `StreamFactoryInterface` | yes | request bodies |
| `cache` | PSR-16 `CacheInterface` | yes | provider metadata and keys, replay protection for logout tokens, DPoP nonces, request objects, client credential tokens |
| `jose` | `Sritterkh\Jose\JoseProvider` | yes | `new WebTokenJoseProvider()` from `sritterkh/jose-web-token` |
| `clock` | PSR-20 `ClockInterface` | no | expiry checks; default: the system clock |
| `keys` | `Sritterkh\OAuth\Credential\KeyProvider` | no | resolving `env://`, `file://`, `plain:` and `inline:` references; implement it for a vault |
| `logger` | PSR-3 `LoggerInterface` | no | failed requests to the provider, claims that could not be read; default: no logging |

Tokens, codes, secrets and assertions are never written to the log.

=== "Symfony HttpClient"

    ```php
    use Nyholm\Psr7\Factory\Psr17Factory;
    use Sritterkh\Jose\WebToken\WebTokenJoseProvider;
    use Sritterkh\OAuth\Http\Environment;
    use Symfony\Component\Cache\Adapter\FilesystemAdapter;
    use Symfony\Component\Cache\Psr16Cache;
    use Symfony\Component\HttpClient\HttpClient;
    use Symfony\Component\HttpClient\Psr18Client;

    $psr17 = new Psr17Factory();

    $environment = new Environment(
        httpClient: new Psr18Client(HttpClient::create(['timeout' => 10, 'max_redirects' => 0]), $psr17, $psr17),
        requestFactory: $psr17,
        streamFactory: $psr17,
        cache: new Psr16Cache(new FilesystemAdapter('openid', 0, __DIR__ . '/var/cache')),
        jose: new WebTokenJoseProvider(),
    );
    ```

    `composer require symfony/http-client symfony/cache nyholm/psr7`

=== "Guzzle"

    ```php
    use GuzzleHttp\Client;
    use GuzzleHttp\Psr7\HttpFactory;
    use Sritterkh\Jose\WebToken\WebTokenJoseProvider;
    use Sritterkh\OAuth\Http\Environment;
    use Symfony\Component\Cache\Adapter\FilesystemAdapter;
    use Symfony\Component\Cache\Psr16Cache;

    $factory = new HttpFactory();

    $environment = new Environment(
        httpClient: new Client(['timeout' => 10, 'connect_timeout' => 5, 'allow_redirects' => false]),
        requestFactory: $factory,
        streamFactory: $factory,
        cache: new Psr16Cache(new FilesystemAdapter('openid', 0, __DIR__ . '/var/cache')),
        jose: new WebTokenJoseProvider(),
    );
    ```

    `composer require guzzlehttp/guzzle symfony/cache`. Any other PSR-16 cache works as well.

=== "php-http/discovery"

    ```php
    use Http\Discovery\Psr17FactoryDiscovery;
    use Http\Discovery\Psr18ClientDiscovery;
    use Sritterkh\Jose\WebToken\WebTokenJoseProvider;
    use Sritterkh\OAuth\Http\Environment;
    use Symfony\Component\Cache\Adapter\FilesystemAdapter;
    use Symfony\Component\Cache\Psr16Cache;

    $environment = new Environment(
        httpClient: Psr18ClientDiscovery::find(),
        requestFactory: Psr17FactoryDiscovery::findRequestFactory(),
        streamFactory: Psr17FactoryDiscovery::findStreamFactory(),
        cache: new Psr16Cache(new FilesystemAdapter('openid', 0, __DIR__ . '/var/cache')),
        jose: new WebTokenJoseProvider(),
    );
    ```

    Finds whatever PSR-18 client and PSR-17 factories are installed. Convenient for libraries, but you can't set
    timeouts or turn off redirects this way, so prefer an explicit client in applications.

=== "With clock and logger"

    ```php
    use Monolog\Handler\StreamHandler;
    use Monolog\Level;
    use Monolog\Logger;
    use Nyholm\Psr7\Factory\Psr17Factory;
    use Sritterkh\Jose\WebToken\WebTokenJoseProvider;
    use Sritterkh\OAuth\Http\Environment;
    use Symfony\Component\Cache\Adapter\RedisAdapter;
    use Symfony\Component\Cache\Psr16Cache;
    use Symfony\Component\Clock\NativeClock;
    use Symfony\Component\HttpClient\HttpClient;
    use Symfony\Component\HttpClient\Psr18Client;

    $psr17 = new Psr17Factory();

    $environment = new Environment(
        httpClient: new Psr18Client(HttpClient::create(['timeout' => 10, 'max_redirects' => 0]), $psr17, $psr17),
        requestFactory: $psr17,
        streamFactory: $psr17,
        cache: new Psr16Cache(new RedisAdapter(RedisAdapter::createConnection('redis://localhost'), 'openid')),
        jose: new WebTokenJoseProvider(),
        clock: new NativeClock(),
        logger: new Logger('openid', [new StreamHandler('php://stderr', Level::Warning)]),
    );
    ```

    `composer require symfony/clock monolog/monolog`, and the `redis` extension for the Redis cache.

## The incoming request

The callback, the back-channel logout and the other endpoints the provider calls read a PSR-7
`ServerRequestInterface`. How you get it depends on your stack:

=== "Plain PHP"

    ```php
    use Nyholm\Psr7\Factory\Psr17Factory;
    use Nyholm\Psr7Server\ServerRequestCreator;

    $psr17 = new Psr17Factory();
    $request = new ServerRequestCreator($psr17, $psr17, $psr17, $psr17)->fromGlobals();
    ```

    `composer require nyholm/psr7 nyholm/psr7-server`; with Guzzle: `GuzzleHttp\Psr7\ServerRequest::fromGlobals()`.

=== "Slim, Mezzio"

    PSR-15 frameworks hand the PSR-7 request to your handler; pass it on as it is:

    ```php
    use Sritterkh\OAuth\Grant\AuthorizationCode\ArrayTransactionStore;

    $app->get('/callback', function (Request $request, Response $response) use ($rp): Response {
        $result = $rp->handleCallback($request, new ArrayTransactionStore($_SESSION));
        // ...
    });
    ```

=== "Symfony"

    ```php
    use Nyholm\Psr7\Factory\Psr17Factory;
    use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;

    $psr17 = new Psr17Factory();
    $request = new PsrHttpFactory($psr17, $psr17, $psr17, $psr17)->createRequest($symfonyRequest);
    ```

    `composer require symfony/psr-http-message-bridge nyholm/psr7`. The [Symfony bundle](examples/symfony.md) does
    this for you.

=== "Laravel"

    With `symfony/psr-http-message-bridge` and `nyholm/psr7` installed, Laravel injects the PSR-7 request into
    controller methods:

    ```php
    <?php

    namespace App\Http\Controllers;

    use Illuminate\Http\RedirectResponse;
    use Psr\Http\Message\ServerRequestInterface;
    use Sritterkh\OAuth\Grant\AuthorizationCode\ArrayTransactionStore;
    use Sritterkh\OpenIdConnect\RelyingParty;

    class LoginController
    {
        public function __construct(private readonly RelyingParty $rp) {}

        public function callback(ServerRequestInterface $request): RedirectResponse
        {
            $pending = session('openid_transactions', []);
            $result = $this->rp->handleCallback($request, new ArrayTransactionStore($pending));
            session(['openid_transactions' => $pending]);
            // find or create the user by $result->idToken->issuer() and $result->subject(), then Auth::login($user)

            return redirect()->intended('/');
        }
    }
    ```

## In a framework container

=== "Symfony"

    ```yaml
    # config/services.yaml
    services:
        Nyholm\Psr7\Factory\Psr17Factory: ~

        app.openid.symfony_client:
            class: Symfony\Contracts\HttpClient\HttpClientInterface
            factory: ['Symfony\Component\HttpClient\HttpClient', 'create']
            arguments: [{ timeout: 10, max_redirects: 0 }]

        app.openid.http_client:
            class: Symfony\Component\HttpClient\Psr18Client
            arguments: ['@app.openid.symfony_client', '@Nyholm\Psr7\Factory\Psr17Factory', '@Nyholm\Psr7\Factory\Psr17Factory']

        app.openid.cache:
            class: Symfony\Component\Cache\Psr16Cache
            arguments: ['@cache.app']

        Sritterkh\Jose\WebToken\WebTokenJoseProvider: ~

        Sritterkh\OAuth\Http\Environment:
            arguments:
                $httpClient: '@app.openid.http_client'
                $requestFactory: '@Nyholm\Psr7\Factory\Psr17Factory'
                $streamFactory: '@Nyholm\Psr7\Factory\Psr17Factory'
                $cache: '@app.openid.cache'
                $jose: '@Sritterkh\Jose\WebToken\WebTokenJoseProvider'
                $logger: '@logger'

        Sritterkh\OpenIdConnect\Configuration\RelyingPartyConfiguration:
            factory: ['Sritterkh\OpenIdConnect\Configuration\RelyingPartyConfiguration', 'fromArray']
            arguments:
                - website
                - issuer: '%env(OIDC_ISSUER)%'
                  client: { id: '%env(OIDC_CLIENT_ID)%', authentication: { method: auto, secret: 'env://OIDC_CLIENT_SECRET' } }
                  redirect_uris: ['%env(OIDC_REDIRECT_URI)%']
                  scopes: [profile, email]

        Sritterkh\OpenIdConnect\RelyingParty:
            factory: ['Sritterkh\OpenIdConnect\RelyingParty', 'create']
            arguments: ['@Sritterkh\OpenIdConnect\Configuration\RelyingPartyConfiguration', '@Sritterkh\OAuth\Http\Environment']
    ```

    Then inject `RelyingParty` into your controllers. The [Symfony bundle](examples/symfony.md) adds the routes, a
    security authenticator and logout on top.

=== "Laravel"

    ```php
    <?php
    // app/Providers/AppServiceProvider.php

    namespace App\Providers;

    use GuzzleHttp\Client;
    use GuzzleHttp\Psr7\HttpFactory;
    use Illuminate\Contracts\Foundation\Application;
    use Illuminate\Support\ServiceProvider;
    use Psr\Log\LoggerInterface;
    use Sritterkh\Jose\WebToken\WebTokenJoseProvider;
    use Sritterkh\OAuth\Http\Environment;
    use Sritterkh\OpenIdConnect\Configuration\RelyingPartyConfiguration;
    use Sritterkh\OpenIdConnect\RelyingParty;

    class AppServiceProvider extends ServiceProvider
    {
        public function register(): void
        {
            $this->app->singleton(Environment::class, static function (Application $app): Environment {
                $factory = new HttpFactory();

                return new Environment(
                    httpClient: new Client(['timeout' => 10, 'connect_timeout' => 5, 'allow_redirects' => false]),
                    requestFactory: $factory,
                    streamFactory: $factory,
                    cache: $app->make('cache')->store(),          // Illuminate\Cache\Repository is a PSR-16 cache
                    jose: new WebTokenJoseProvider(),
                    logger: $app->make(LoggerInterface::class),
                );
            });

            $this->app->singleton(RelyingParty::class, static fn(Application $app): RelyingParty => RelyingParty::create(
                RelyingPartyConfiguration::fromArray('website', [
                    'issuer' => config('services.oidc.issuer'),
                    'client' => ['id' => config('services.oidc.client_id'), 'authentication' => ['method' => 'auto', 'secret' => 'env://OIDC_CLIENT_SECRET']],
                    'redirect_uris' => [config('services.oidc.redirect_uri')],
                    'scopes' => ['profile', 'email'],
                ]),
                $app->make(Environment::class),
            ));
        }
    }
    ```

    With `'oidc' => ['issuer' => env('OIDC_ISSUER'), 'client_id' => env('OIDC_CLIENT_ID'), 'redirect_uri' =>
    env('OIDC_REDIRECT_URI')]` in `config/services.php`. Composer: `guzzlehttp/guzzle` comes with Laravel; add
    `sritterkh/openid-connect` and `sritterkh/jose-web-token`. The [Laravel package](examples/laravel.md) adds
    routes, the session guard login, linked users and logout on top.

## What the services must do

### HTTP client

- **Timeouts.** A provider that doesn't answer shouldn't block your workers: 10 seconds total and 5 for the
  connection are a reasonable start.
- **No redirects.** OAuth endpoints answer directly. Following a redirect from the token endpoint could send the
  client's credentials somewhere else, so turn redirects off.
- **Keep TLS verification on.** Never disable certificate checks; for an internal CA, give the client its bundle
  (`cafile` in Symfony HttpClient, `verify` in Guzzle).
- **Proxies** are configured on the client as usual.
- **Mutual TLS** needs a client that presents the certificate. The `mtls` extension takes a second client for that,
  see [certificate-bound tokens](features/sender-constrained-tokens.md#mtls-bound-tokens).

### Cache

The cache holds more than performance data:

| Entry | Lifetime | Why it matters |
|---|---|---|
| provider metadata and keys | `metadata_cache_ttl` (default 1 hour) | without it, every login fetches them again |
| `jti` of logout tokens | until the token expires | replay protection: a logout token is accepted once |
| DPoP nonces | minutes | fewer retries |
| request objects | until they expire | the provider fetches them by reference |
| client credential tokens | until shortly before they expire | one token for many requests |

So it must **persist between requests** (not an array cache) and be **shared by all servers** of the application
(Redis, Memcached, a database). The filesystem works for a single server. An array cache is only for tests.

### Clock

The system clock is the default. Inject a PSR-20 clock to control time in tests (`FrozenClock` of the test kit,
`MockClock` of `symfony/clock`). Clock differences to the provider are tolerated up to `settings.max_clock_skew`
(default 120 seconds); keep your servers synchronised with NTP.

### Logger

Any PSR-3 logger. The library logs failed requests to the provider and claims it could not use (an access token
that isn't a valid JWT, an unresolvable claim source). Failed validations are thrown as exceptions: log
`$exception->getMessage()` with `$exception->context()`, which name the reason and are usually the fastest way to find
out why a login fails. Neither contains tokens or secrets.

### Keys and secrets

Configurations refer to secrets and keys instead of containing them: `env://NAME`, `file:///path`, `plain:value`
(for values your application already keeps securely) and `inline:{...}` for keys. To read them from a vault,
implement `KeyProvider` and pass it as `keys`. See [secrets and keys](guides/configuration.md#secrets-and-keys).

### Session and transaction

Between the redirect to the provider and the callback, the transaction (state, PKCE verifier, nonce) must be kept
bound to the browser. `ArrayTransactionStore` works on the PHP session, `TransactionStore` can be implemented on top
of a framework session, and `TransactionCookie` of the [integration kit](reference/integration-kit.md) keeps it in an
encrypted cookie, which also works for callbacks with `response_mode=form_post`. See
[login in your application](guides/login.md#login-route).

## Next

[Getting started](getting-started.md){ .md-button .md-button--primary } builds a complete login with this
environment.
