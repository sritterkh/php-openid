# OAuth 2.x and OpenID Connect for PHP

The complete implementation of current OAuth 2.x and OpenID Connect for PHP 8.4: sign users in with any OpenID
Provider, call APIs, connect services and devices, and end sessions with every logout specification. Secure by default,
built on PSR interfaces only, and tested against the OpenID Foundation conformance suite. Integrations for TYPO3,
WordPress, Symfony, Laravel and Contao are built on it.

[![CI](https://github.com/sritterkh/php-openid/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/sritterkh/php-openid/actions/workflows/ci.yml)
[![OpenID conformance](https://github.com/sritterkh/php-openid/actions/workflows/conformance.yml/badge.svg?branch=main)](conformance/README.md)
[![Mutation testing](https://github.com/sritterkh/php-openid/actions/workflows/mutation.yml/badge.svg?branch=main)](https://github.com/sritterkh/php-openid/actions/workflows/mutation.yml)
[![Security](https://github.com/sritterkh/php-openid/actions/workflows/security.yml/badge.svg?branch=main)](https://github.com/sritterkh/php-openid/actions/workflows/security.yml)
[![Coverage](https://codecov.io/gh/sritterkh/php-openid/graph/badge.svg)](https://codecov.io/gh/sritterkh/php-openid)
[![PHPStan](https://img.shields.io/badge/PHPStan-level%20max-brightgreen.svg)](phpstan.neon.dist)
[![PHP](https://img.shields.io/badge/PHP-%E2%89%A5%208.4-777bb4.svg?logo=php&logoColor=white)](composer.json)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

> [!NOTE]
> The libraries and the integrations for TYPO3, WordPress, Symfony, Laravel and Contao are released (see
> [Packages](#packages)); more integrations are planned (see [Planned integrations](#planned-integrations)).

**Documentation: <https://sritterkh.github.io/php-openid/>**

## Why?

There was no complete, maintained implementation of current OAuth and OpenID Connect for PHP. The existing libraries
cover parts of the standards, lag behind current security practice or only work in one framework. This project covers
the whole set:

- Scope: OAuth 2.0/2.1 including PKCE, PAR, JAR, DPoP, mTLS, RAR, Token Exchange, Device Flow and Step-up; OpenID
  Connect Core, Discovery, Dynamic Registration, all logout specifications and `prompt=create`.
- A baseline profile based on [RFC 9700](https://www.rfc-editor.org/rfc/rfc9700) is always active. Security profiles
  such as OAuth 2.1 and FAPI 2.0 restrict the configuration and are checked at build time and at runtime. You can add
  your own profiles.
- The libraries depend only on PSR interfaces. Routing, sessions and user management stay with your framework; the
  libraries handle the protocol. One application can run any number of independently configured clients.
- Each validation rule points to the section of the specification it comes from and has a test. On every change the
  relying party runs against the [OpenID Foundation conformance suite](conformance/README.md): the Basic, Form Post,
  Config and Dynamic RP certification plans, the FAPI 2.0 Security Profile RP plan, refresh, third-party initiated login
  and all logout plans.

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

`$environment` holds the PSR services (HTTP client, factories, cache); the
[installation guide](https://sritterkh.github.io/php-openid/installation/) shows the setup for Symfony HttpClient,
Guzzle, Symfony, Laravel, Slim and plain PHP, and [getting started](https://sritterkh.github.io/php-openid/getting-started/)
builds a complete login in two files. A runnable example with a preconfigured Keycloak is in
[`examples/plain-php`](examples/plain-php).

## Packages

| Package | Description | Version |
|---|---|---|
| [`sritterkh/jose`](packages/jose) | Backend-independent JOSE contracts: JWK, JWS, JWE, algorithm policies, key selection | [![Packagist](https://img.shields.io/packagist/v/sritterkh/jose.svg)](https://packagist.org/packages/sritterkh/jose) |
| [`sritterkh/jose-web-token`](packages/jose-web-token) | JOSE backend based on [web-token/jwt-library](https://github.com/web-token/jwt-framework) | [![Packagist](https://img.shields.io/packagist/v/sritterkh/jose-web-token.svg)](https://packagist.org/packages/sritterkh/jose-web-token) |
| [`sritterkh/oauth-client`](packages/oauth-client) | OAuth 2.x client: authorization code + PKCE, metadata, `private_key_jwt`, RFC 9207, revocation, introspection, security profiles | [![Packagist](https://img.shields.io/packagist/v/sritterkh/oauth-client.svg)](https://packagist.org/packages/sritterkh/oauth-client) |
| [`sritterkh/openid-connect`](packages/openid-connect) | OpenID Connect relying party: complete ID token validation, UserInfo, claims, `prompt=create`, EAP ACR | [![Packagist](https://img.shields.io/packagist/v/sritterkh/openid-connect.svg)](https://packagist.org/packages/sritterkh/openid-connect) |
| [`sritterkh/oauth-test-kit`](packages/oauth-test-kit) | In-process OpenID Provider and test doubles for end-to-end tests | [![Packagist](https://img.shields.io/packagist/v/sritterkh/oauth-test-kit.svg)](https://packagist.org/packages/sritterkh/oauth-test-kit) |
| [`sritterkh/integration-kit`](packages/integration-kit) | Building blocks of the integrations: access conditions, mapping rules, encrypted transaction and state cookies | [![Packagist](https://img.shields.io/packagist/v/sritterkh/integration-kit.svg)](https://packagist.org/packages/sritterkh/integration-kit) |
| [`sritterkh/typo3-oidcauthentication`](packages/typo3-oidcauthentication) | TYPO3 13/14 extension: frontend and backend login, provisioning, step-up, account actions, backend module | [![Packagist](https://img.shields.io/packagist/v/sritterkh/typo3-oidcauthentication.svg)](https://packagist.org/packages/sritterkh/typo3-oidcauthentication) |
| [`sritterkh/symfony-bundle`](packages/symfony-bundle) | Symfony 7.4/8 bundle: security authenticator, several providers, access conditions, users from claims or your own loader, single logout | [![Packagist](https://img.shields.io/packagist/v/sritterkh/symfony-bundle.svg)](https://packagist.org/packages/sritterkh/symfony-bundle) |
| [`sritterkh/laravel-openid`](packages/laravel-openid) | Laravel 13 package: session guard login, several providers, access conditions, users linked by issuer and subject, single logout | [![Packagist](https://img.shields.io/packagist/v/sritterkh/laravel-openid.svg)](https://packagist.org/packages/sritterkh/laravel-openid) |
| [`sritterkh/contao-oidcauthentication`](packages/contao-oidcauthentication) | Contao 5.7/6 bundle: members and backend users, login buttons, access conditions and group mapping, single logout, identities in the backend, password login policy | [![Packagist](https://img.shields.io/packagist/v/sritterkh/contao-oidcauthentication.svg)](https://packagist.org/packages/sritterkh/contao-oidcauthentication) |
| [`sritterkh/wordpress-oidcauthentication`](packages/wordpress-oidcauthentication) | WordPress plugin *Chevalier SSO for OpenID Connect* (slug `chevalier-sso`): login page and shortcode, several providers, provisioning, role mapping, single logout, password login policy | [![Packagist](https://img.shields.io/packagist/v/sritterkh/wordpress-oidcauthentication.svg)](https://packagist.org/packages/sritterkh/wordpress-oidcauthentication) |

All packages are developed in this monorepository and published as read-only split repositories.

## Planned integrations

Ordered by expected effort and benefit, easiest first:

| # | Integration | Basis | Status |
|---|---|---|---|
| 1 | WordPress | own plugin API | released (1.1.0) |
| 2 | Symfony | bundle, security authenticator | released (1.2.0) |
| 3 | Laravel | service provider, guard | released (1.2.0) |
| 4 | Contao | Symfony bundle (frontend members, backend users) | released (1.2.0) |
| 5 | Shopware 6 | Symfony bundle (customers, administration users) | planned |
| 6 | Drupal | module (Symfony components) | planned |
| 7 | Mautic | Symfony plugin (users) | planned |
| 8 | Magento / Adobe Commerce | module (customers, admin users) | planned |
| 9 | Matomo | plugin (users) | planned |
| 10 | Nextcloud | app (users) | planned |

The architecture is described in the [concept document](docs/concept/architecture.md) (German).

## Development

Requirements: PHP ≥ 8.4 with the `openssl`, `gmp` and `sodium` extensions, Composer 2.

```bash
composer install
composer check          # coding style, static analysis, tests, monorepo consistency
composer test           # all test suites
composer test:coverage  # requires pcov or Xdebug
composer mutation       # mutation testing (requires a coverage driver)
```

Local installations with a preconfigured Keycloak for manual tests (`docker compose up -d --build` in the
directory):

| Example | URL |
|---|---|
| [`examples/typo3`](examples/typo3): TYPO3 14 with the extension | http://localhost:8080/ |
| [`examples/wordpress`](examples/wordpress): WordPress 7 with the plugin | http://localhost:8090/ |
| [`examples/symfony`](examples/symfony): Symfony 8 application with the bundle | http://localhost:8092/ |
| [`examples/contao`](examples/contao): Contao 6 with the bundle | http://localhost:8094/ |

See [CONTRIBUTING.md](CONTRIBUTING.md) for conventions and the pull request process.

## Security

Please do not report vulnerabilities in public issues. See [SECURITY.md](SECURITY.md).

## License

All packages are released under the [MIT License](LICENSE).
