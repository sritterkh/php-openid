# Getting started

This page walks through a login with OpenID Connect in a plain PHP application. Frameworks are covered by the
[integrations](integrations/index.md), which do all of this for you.

## Requirements

PHP 8.4 or later with the `openssl`, `sodium` and (for elliptic curves) `gmp` extensions, a PSR-18 HTTP client, PSR-17
factories and a PSR-16 cache.

```bash
composer require sritterkh/openid-connect sritterkh/jose-web-token nyholm/psr7 symfony/http-client symfony/cache
```

`sritterkh/openid-connect` depends on `sritterkh/oauth-client` and the JOSE contracts of `sritterkh/jose`;
`sritterkh/jose-web-token` provides their implementation.

## 1. The environment

The services the libraries use, normally provided by the container of your framework:

```php
use Nyholm\Psr7\Factory\Psr17Factory;
use Sritterkh\Jose\WebToken\WebTokenJoseProvider;
use Sritterkh\OAuth\Http\Environment;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Psr16Cache;
use Symfony\Component\HttpClient\Psr18Client;

$factory = new Psr17Factory();
$environment = new Environment(
    new Psr18Client(),                        // PSR-18 HTTP client
    $factory,                                 // PSR-17 request factory
    $factory,                                 // PSR-17 stream factory
    new Psr16Cache(new FilesystemAdapter()),  // PSR-16 cache: metadata, keys, replay protection
    new WebTokenJoseProvider(),
);
```

## 2. The relying party

```php
use Sritterkh\OAuth\ClientAuth\AutomaticClientAuthentication;
use Sritterkh\OAuth\Credential\SecretReference;
use Sritterkh\OpenIdConnect\Configuration\RelyingPartyConfiguration;
use Sritterkh\OpenIdConnect\RelyingParty;

$rp = RelyingParty::create(
    RelyingPartyConfiguration::builder('website')
        ->issuer('https://id.example.com/realms/main')
        ->clientId('website')
        ->clientAuthentication(new AutomaticClientAuthentication(secret: SecretReference::environment('OIDC_CLIENT_SECRET')))
        ->redirectUri('https://www.example.com/auth/callback')
        ->scopes('profile', 'email')
        ->build(),
    $environment,
);
```

The client discovers the provider, then negotiates the strongest options both sides support: here `client_secret_jwt`
if the provider offers it, pushed authorization requests, PKCE with S256 and issuer identification. See
[Security](concepts/security.md).

## 3. Login and callback

```php
use Sritterkh\OAuth\Grant\AuthorizationCode\ArrayTransactionStore;

// Login route
$redirect = $rp->authorize();
new ArrayTransactionStore($_SESSION)->save($redirect->transaction);
header('Location: ' . $redirect->url);

// Callback route (the redirect URI)
$result = $rp->handleCallback($psr7ServerRequest, new ArrayTransactionStore($_SESSION));
$result->subject();                    // stable user identifier, together with the issuer
$result->claims()->email();            // ID token and UserInfo claims combined
$result->claims()->emailVerified();
$result->tokens;                       // access and refresh token
```

The callback validates state, PKCE, the issuer of the response, the token response and the ID token (signature, `iss`,
`aud`, `azp`, `exp`, `iat`, `nonce`, `at_hash`, `auth_time`). Anything wrong throws an exception with a stable error
code; see [error handling](library/oauth-client.md#error-handling).

Identify users by **issuer and subject**, not by e-mail address. Which claims come from where is described in
[Claims and mapping](concepts/claims.md).

## 4. Check the setup

```php
$report = $rp->assessSecurity();
$report->grade();                      // "A" … "F"
foreach ($report->issues() as $finding) {
    echo $finding->message, ' → ', $finding->recommendation, "\n";
}
```

## Next steps

- Try the runnable [examples](examples.md) with a preconfigured Keycloak.
- Configure clients from arrays (YAML, database, admin forms): [configuration](concepts/configuration.md).
- Logout, step-up, third-party initiated login and dynamic registration: [`sritterkh/openid-connect`](library/openid-connect.md).
- Test your integration without a real provider: [`sritterkh/oauth-test-kit`](library/oauth-test-kit.md).
