# OAuth 2.x and OpenID Connect for PHP

**php-openid is a complete implementation of current OAuth 2.x and OpenID Connect for PHP applications.** It signs
users in with any OpenID Provider, calls APIs with their tokens, connects services without a user, handles devices,
and ends sessions with every logout specification. Security best practice is the default, and the relying party is
tested against the conformance suite of the OpenID Foundation on every change.

It is a library, not a framework: it handles the protocol, while routing, sessions and users stay in your
application. It depends only on PSR interfaces, so it fits any stack, from a single PHP file to Symfony, Laravel or a
CMS.

[Getting started](getting-started.md){ .md-button .md-button--primary } [Installation](installation.md){ .md-button } [Features](features/index.md){ .md-button }

<div class="grid cards" markdown>

-   :material-puzzle: **Complete**

    Authorization code with PKCE, PAR, JAR, DPoP, mutual TLS, rich authorization requests, token exchange, device
    flow, client credentials, JWT bearer, step-up; OpenID Connect Core, Discovery, Dynamic Registration, all logout
    specifications. [All features](features/index.md)

-   :material-shield-check: **Secure by default**

    PKCE and complete ID token validation are always on; issuer identification and pushed authorization requests
    whenever the provider supports them.
    Profiles for OAuth 2.1 and FAPI 2.0 restrict the configuration when it is built and at runtime, and a security
    assessment grades the result. [Security](guides/security.md)

-   :material-check-decagram: **Proven**

    The relying party passes the Basic, Form Post, Config and Dynamic RP certification plans, the FAPI 2.0 plan and
    all logout plans of the [OpenID Foundation conformance suite](features/conformance.md). Every validation rule
    names its specification section and has a test; mutation testing and PHPStan at the highest level run on every
    change.

-   :material-language-php: **Fits your stack**

    PSR-18 and PSR-17 for HTTP, PSR-16 for caching, PSR-20 for time, PSR-3 for logs. Bring Guzzle or Symfony
    HttpClient, Redis or the filesystem; [installation](installation.md) shows the setups. One application can run
    any number of clients.

</div>

## Which package do you need?

| You want to | Use |
|---|---|
| sign users in with Keycloak, Microsoft Entra ID, Google, Auth0 or any other OpenID Provider | [`sritterkh/openid-connect`](reference/openid-connect.md) |
| call APIs, connect services (client credentials, token exchange), authorize devices | [`sritterkh/oauth-client`](reference/oauth-client.md) |
| add login to Symfony, Laravel, TYPO3, WordPress or Contao without writing code | an [integration](examples/index.md), built on the library |
| build an integration for another framework or CMS | the library plus the [integration kit](reference/integration-kit.md) |
| test your login without a real provider | [`sritterkh/oauth-test-kit`](guides/testing.md) |

`sritterkh/jose-web-token` provides signatures and encryption for all of them.

## A first look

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
        ->build(),
    $environment,                                                 // HTTP client, cache, …: see Installation
);

$redirect = $rp->authorize();                                     // login route: redirect to $redirect->url
$result = $rp->handleCallback($request, $transactionStore);       // callback route: everything validated
$result->subject();                                               // who signed in
$result->claims()->email();
$rp->assessSecurity()->grade();                                   // "A" … "F"
```

The complete, runnable version of this example is in [getting started](getting-started.md).

## Guides

| | |
|---|---|
| [Installation and PSR services](installation.md) | requirements, packages, the environment for every common stack |
| [Login in your application](guides/login.md) | routes, transactions, authentication options, errors |
| [Configuration](guides/configuration.md) | builder and array schema, client authentication, secrets and keys |
| [Claims and user data](guides/claims.md) | claims by source, access token claims, users and rules |
| [Tokens, APIs and logout](guides/tokens-and-logout.md) | calling APIs, refresh, RP-initiated, back- and front-channel logout |
| [Security](guides/security.md) | baseline, profiles, negotiation, assessment, DPoP, mTLS, JAR |
| [APIs without a user, devices and more](guides/grants.md) | client credentials, device flow, token exchange, RAR |
| [Testing your integration](guides/testing.md) | an in-process OpenID Provider for your tests |
| [Building a framework integration](guides/framework-integration.md) | the pieces every integration needs |

## Packages

| Package | Purpose |
|---|---|
| [`sritterkh/openid-connect`](reference/openid-connect.md) | OpenID Connect relying party: login, ID token validation, UserInfo, claims, logout |
| [`sritterkh/oauth-client`](reference/oauth-client.md) | OAuth 2.x client: all grants, security profiles, negotiation, DPoP, mTLS, JAR |
| [`sritterkh/jose`](reference/jose.md) | backend-independent JOSE contracts: JWK, JWS, JWE, algorithm policies |
| [`sritterkh/jose-web-token`](reference/jose-web-token.md) | JOSE backend based on web-token/jwt-library |
| [`sritterkh/oauth-test-kit`](reference/oauth-test-kit.md) | in-process OpenID Provider and test doubles |
| [`sritterkh/integration-kit`](reference/integration-kit.md) | building blocks for integrations: claim references, access conditions, encrypted cookies |

## Built on the library

The integrations for [TYPO3](examples/typo3.md), [WordPress](examples/wordpress.md), [Symfony](examples/symfony.md),
[Contao](examples/contao.md) and [Laravel](examples/laravel.md) use nothing but the library and the integration kit
for the protocol. They are ready to install, and they show how the library fits into a framework; a
[plain PHP application](examples/plain-php.md) shows it without one. The [overview](examples/index.md) compares them.
