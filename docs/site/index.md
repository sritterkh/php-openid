# OAuth 2.x and OpenID Connect for PHP

**Standards-compliant OAuth 2.x and OpenID Connect for PHP — secure by default, framework-agnostic, profile-driven.**

php-openid is a family of PHP libraries for clients of OAuth 2.x authorization servers and relying parties of OpenID
Providers, plus ready-made integrations for TYPO3, WordPress, Symfony and Laravel. The libraries speak the protocol;
your application keeps routing, sessions and user management.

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

## Packages

| Package | Purpose |
|---|---|
| [`sritterkh/openid-connect`](library/openid-connect.md) | OpenID Connect relying party: login, ID token validation, UserInfo, claims, logout |
| [`sritterkh/oauth-client`](library/oauth-client.md) | OAuth 2.x client: all grants, security profiles, negotiation, DPoP, mTLS, JAR |
| [`sritterkh/jose`](library/jose.md) | Backend-independent JOSE contracts: JWK, JWS, JWE, algorithm policies |
| [`sritterkh/jose-web-token`](library/jose-web-token.md) | JOSE backend based on web-token/jwt-library |
| [`sritterkh/oauth-test-kit`](library/oauth-test-kit.md) | In-process OpenID Provider and test doubles for your tests |
| [`sritterkh/integration-kit`](library/integration-kit.md) | Building blocks of integrations: claim references, access conditions, encrypted cookies |

| Integration | Package |
|---|---|
| [TYPO3 13/14](integrations/typo3.md) | `sritterkh/typo3-oidcauthentication` (extension key `oidcauthentication`) |
| [WordPress](integrations/wordpress.md) | `sritterkh/wordpress-oidcauthentication` |
| [Symfony 7.4/8](integrations/symfony.md) | `sritterkh/symfony-bundle` |
| [Laravel 13](integrations/laravel.md) | `sritterkh/laravel-openid` |

## A first look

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
$result->claims()->email();
$rp->assessSecurity()->grade();                                 // "A" … "F"
```

Continue with [Getting started](getting-started.md), or pick an [integration](integrations/index.md) for your
framework.
