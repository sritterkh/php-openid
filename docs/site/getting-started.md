# Getting started

A complete login with OpenID Connect in plain PHP: two files, about 80 lines, no framework. It runs as shown here;
the same code was tested against Keycloak. In a framework, only the routing, the session and the way you get the
PSR-7 request change; see [installation](installation.md).

## What you need

- PHP 8.4 or later with `openssl` (and `sodium` for EdDSA keys);
- a client registered at your OpenID Provider (Keycloak, Microsoft Entra ID, Google, Auth0, …) with the redirect URI
  `http://localhost:8000/callback`, its issuer URL, client ID and client secret.

```bash
mkdir openid-demo && cd openid-demo
composer require sritterkh/openid-connect sritterkh/jose-web-token \
    symfony/http-client symfony/cache nyholm/psr7 nyholm/psr7-server
```

`sritterkh/openid-connect` brings `sritterkh/oauth-client` and the JOSE contracts; `sritterkh/jose-web-token`
implements them. Symfony HttpClient (PSR-18), Symfony Cache (PSR-16) and nyholm/psr7 (PSR-7, PSR-17) are one choice
among many; [installation](installation.md#the-environment) shows Guzzle and others.

## 1. The relying party: `bootstrap.php`

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7\Factory\Psr17Factory;
use Sritterkh\Jose\WebToken\WebTokenJoseProvider;
use Sritterkh\OAuth\ClientAuth\AutomaticClientAuthentication;
use Sritterkh\OAuth\Credential\SecretReference;
use Sritterkh\OAuth\Http\Environment;
use Sritterkh\OpenIdConnect\Configuration\RelyingPartyConfiguration;
use Sritterkh\OpenIdConnect\RelyingParty;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Psr16Cache;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;

require __DIR__ . '/vendor/autoload.php';

$psr17 = new Psr17Factory();

// The services the library uses: HTTP client, factories, cache and the JOSE implementation
$environment = new Environment(
    httpClient: new Psr18Client(HttpClient::create(['timeout' => 10, 'max_redirects' => 0]), $psr17, $psr17),
    requestFactory: $psr17,
    streamFactory: $psr17,
    cache: new Psr16Cache(new FilesystemAdapter('openid', 0, __DIR__ . '/var/cache')),
    jose: new WebTokenJoseProvider(),
);

// What to talk to: the provider and how this client is registered there
$rp = RelyingParty::create(
    RelyingPartyConfiguration::builder('website')
        ->issuer(getenv('OIDC_ISSUER') ?: 'https://id.example.com/realms/main')
        ->clientId(getenv('OIDC_CLIENT_ID') ?: 'website')
        ->clientAuthentication(new AutomaticClientAuthentication(secret: SecretReference::environment('OIDC_CLIENT_SECRET')))
        ->redirectUri(getenv('OIDC_REDIRECT_URI') ?: 'http://localhost:8000/callback')
        ->scopes('profile', 'email')
        ->build(),
    $environment,
);

return [$rp, $psr17];
```

The secret is read from the environment variable when it is needed; it never appears in the configuration. On the
first use, the client loads the provider's metadata and negotiates the strongest options both sides support: with
Keycloak that is `client_secret_jwt`, pushed authorization requests, PKCE with S256 and issuer identification.

## 2. Login, callback, logout: `public/index.php`

```php
<?php

declare(strict_types=1);

use Nyholm\Psr7Server\ServerRequestCreator;
use Sritterkh\OAuth\Exception\OAuthException;
use Sritterkh\OAuth\Grant\AuthorizationCode\ArrayTransactionStore;

[$rp, $psr17] = require __DIR__ . '/../bootstrap.php';

session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);
$transactions = new ArrayTransactionStore($_SESSION);

switch (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)) {
    case '/login':
        $redirect = $rp->authorize();                     // state, nonce, PKCE; pushed to the provider if it supports PAR
        $transactions->save($redirect->transaction);      // kept until the callback, bound to this browser
        header('Location: ' . $redirect->url);
        exit;

    case '/callback':
        $request = new ServerRequestCreator($psr17, $psr17, $psr17, $psr17)->fromGlobals();
        try {
            $result = $rp->handleCallback($request, $transactions);
        } catch (OAuthException $exception) {
            error_log($exception->getMessage());          // the reason, for you
            http_response_code(400);
            echo htmlspecialchars($exception->publicMessage());   // safe to show to the user
            exit;
        }
        session_regenerate_id(true);                      // new session ID after login
        $_SESSION['user'] = [
            'issuer' => $result->idToken->issuer(),       // issuer and subject identify the user
            'subject' => $result->subject(),
            'name' => $result->claims()->name(),
        ];
        header('Location: /');
        exit;

    case '/logout':
        session_destroy();
        header('Location: /');
        exit;

    default:
        $user = $_SESSION['user'] ?? null;
        echo $user === null
            ? '<a href="/login">Sign in</a>'
            : 'Hello ' . htmlspecialchars($user['name'] ?? $user['subject']) . ' · <a href="/logout">Sign out</a>';
}
```

## 3. Run it

```bash
OIDC_ISSUER=https://id.example.com/realms/main \
OIDC_CLIENT_ID=website \
OIDC_CLIENT_SECRET=… \
php -S localhost:8000 -t public
```

Open <http://localhost:8000> and sign in. Plain HTTP is accepted only for loopback addresses like `localhost`; in
production, every URL must use HTTPS.

The callback validated `state`, the PKCE verifier, the issuer of the response, the token response and the ID token
(signature, `iss`, `aud`, `azp`, `exp`, `iat`, `nonce`, `at_hash`) and fetched the UserInfo claims before your code got
`$result`. If anything is wrong, you get an `OAuthException` with a stable `errorCode()`; see
[errors](guides/login.md#errors).

## 4. Check the setup

```php
[$rp] = require __DIR__ . '/bootstrap.php';

$report = $rp->assessSecurity();
echo $report->grade(), "\n";                               // "A" … "F"
foreach ($report->issues() as $finding) {
    echo $finding->message, ' → ', $finding->recommendation, "\n";
}
```

For the setup above, Keycloak gets a B. The findings explain what's missing, for example `private_key_jwt` instead
of a shared secret (see [client authentication](features/client-authentication.md#private-key-jwt)) or DPoP.

## Next steps

- What the example leaves out: RP-initiated, back- and front-channel [logout](features/logout.md), keeping tokens
  for [API calls](features/tokens.md) and [refreshing](features/login.md#refresh) them.
- Users in your application, claims and access rules: [claims and user data](guides/claims.md).
- Configuration from YAML, a database or an admin form: [configuration](guides/configuration.md).
- Everything the library supports, with the specifications and the conformance tests: [features](features/index.md).
- Tests without a real provider: [testing your integration](guides/testing.md).
- A larger runnable example with a preconfigured Keycloak: [plain PHP](examples/plain-php.md).
