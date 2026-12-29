# OAuth 2.x and OpenID Connect for PHP

**Standards-compliant OAuth 2.x and OpenID Connect for your PHP application — secure by default, framework-agnostic,
profile-driven.**

php-openid is a family of libraries for relying parties of OpenID Providers and clients of OAuth 2.x authorization
servers. They speak the protocol; your application keeps routing, sessions and user management. Add login with
Keycloak, Microsoft Entra ID, Google, Auth0 or any other OpenID Provider to your own project with a few lines of code —
or build integrations for your platform on top of them.

<div class="grid cards" markdown>

-   :material-shield-check: **Secure by default**

    PKCE, issuer identification (RFC 9207), pushed authorization requests and complete ID token validation are always
    on. Security profiles (OAuth 2.1, FAPI 2.0) restrict the configuration at build time and at runtime.

-   :material-puzzle: **Complete**

    Authorization code with PKCE, PAR, JAR, DPoP, mutual TLS, RAR, token exchange, device flow, step-up; OpenID Connect
    Core, Discovery, Dynamic Registration and all logout specifications.

-   :material-language-php: **Framework-agnostic**

    Only PSR interfaces: PSR-7/17/18 for HTTP, PSR-16 for caching, PSR-20 for time, PSR-3 for logs. Any number of
    independently configured clients in one application.

-   :material-check-decagram: **Verified**

    Every validation rule is traced to its specification section and tested. The relying party passes the OpenID
    Foundation conformance suite (Basic, Form Post, Config, Dynamic, FAPI 2.0, logout plans) on every change.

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
[Contao](examples/contao.md) and [Laravel](examples/laravel.md) show it inside frameworks — use them as they are, or as a template for your own; see the
[overview](examples/index.md).
