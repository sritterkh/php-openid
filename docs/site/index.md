# OAuth 2.x and OpenID Connect for PHP

php-openid is a set of PHP libraries for relying parties of OpenID Providers and clients of OAuth 2.x authorization
servers. The libraries handle the protocol. Routing, sessions and user management stay in your application. You can
use them to add login with Keycloak, Microsoft Entra ID, Google, Auth0 or any other OpenID Provider to your own
project, or build an integration for a framework or CMS on top of them.

<div class="grid cards" markdown>

-   :material-shield-check: **Defaults and profiles**

    PKCE, issuer identification (RFC 9207), pushed authorization requests and full ID token validation are always on.
    Security profiles (OAuth 2.1, FAPI 2.0) restrict the configuration when it is built and again at runtime.

-   :material-puzzle: **Specifications**

    Authorization code with PKCE, PAR, JAR, DPoP, mutual TLS, RAR, token exchange, device flow, step-up; OpenID Connect
    Core, Discovery, Dynamic Registration and all logout specifications.

-   :material-language-php: **PSR interfaces**

    PSR-7/17/18 for HTTP, PSR-16 for caching, PSR-20 for time, PSR-3 for logs, nothing framework-specific. One
    application can run several independently configured clients.

-   :material-check-decagram: **Conformance tests**

    Each validation rule cites its specification section and has a test. On every change the relying party runs
    through the OpenID Foundation [conformance suite](features/conformance.md) (Basic, Form Post, Config, Dynamic,
    FAPI 2.0, logout plans).

</div>

## In your project

```bash
composer require sritterkh/openid-connect sritterkh/jose-web-token
```

```php
$rp = RelyingParty::create(
    RelyingPartyConfiguration::builder('website')
        ->issuer('https://id.example.com/realms/main')
        ->clientId('website')
        ->clientAuthentication(new AutomaticClientAuthentication(secret: SecretReference::environment('OIDC_CLIENT_SECRET')))
        ->redirectUri('https://www.example.com/auth/callback')
        ->build(),
    $environment,
);

$redirect = $rp->authorize();                                   // login route
$result = $rp->handleCallback($request, $transactionStore);     // callback route
$result->subject();                                             // who signed in
$result->claims()->email();
$rp->assessSecurity()->grade();                                 // "A" … "F"
```

[Getting started](getting-started.md){ .md-button .md-button--primary } [Login in your application](guides/login.md){ .md-button }

## Guides

| | |
|---|---|
| [Login in your application](guides/login.md) | routes, transactions, authentication options, errors |
| [Configuration](guides/configuration.md) | builder and array schema, client authentication, secrets and keys |
| [Claims and user data](guides/claims.md) | claims by source, access token claims, users and rules |
| [Tokens, APIs and logout](guides/tokens-and-logout.md) | calling APIs, refresh, RP-initiated, back- and front-channel logout |
| [Security](guides/security.md) | baseline, profiles, negotiation, assessment, DPoP, mTLS, JAR |
| [APIs without a user, devices and more](guides/grants.md) | client credentials, device flow, token exchange, RAR |
| [Testing your integration](guides/testing.md) | an in-process OpenID Provider for your tests |
| [Building a framework integration](guides/framework-integration.md) | the pieces every integration needs |

## Features

The [features](features/index.md) list every flow and extension with the sections of the specifications, the
conformance modules and tests that cover it, and the integrations that support it.

## Packages

| Package | Purpose |
|---|---|
| [`sritterkh/openid-connect`](reference/openid-connect.md) | OpenID Connect relying party: login, ID token validation, UserInfo, claims, logout |
| [`sritterkh/oauth-client`](reference/oauth-client.md) | OAuth 2.x client: all grants, security profiles, negotiation, DPoP, mTLS, JAR |
| [`sritterkh/jose`](reference/jose.md) | backend-independent JOSE contracts: JWK, JWS, JWE, algorithm policies |
| [`sritterkh/jose-web-token`](reference/jose-web-token.md) | JOSE backend based on web-token/jwt-library |
| [`sritterkh/oauth-test-kit`](reference/oauth-test-kit.md) | in-process OpenID Provider and test doubles |
| [`sritterkh/integration-kit`](reference/integration-kit.md) | building blocks for integrations: claim references, access conditions, encrypted cookies |

## Examples

A [plain PHP application](examples/plain-php.md) shows the library without a framework. Complete integrations for
[TYPO3](examples/typo3.md), [WordPress](examples/wordpress.md), [Symfony](examples/symfony.md),
[Contao](examples/contao.md) and [Laravel](examples/laravel.md) show it inside frameworks. You can use them as they
are or as a starting point for your own; see the [overview](examples/index.md).
