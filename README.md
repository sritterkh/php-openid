# Authwerk

**Standards-compliant OAuth 2.x and OpenID Connect for PHP — secure by default, framework-agnostic, profile-driven.**

[![CI](https://github.com/authwerk/authwerk/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/authwerk/authwerk/actions/workflows/ci.yml)
[![Mutation testing](https://github.com/authwerk/authwerk/actions/workflows/mutation.yml/badge.svg?branch=main)](https://github.com/authwerk/authwerk/actions/workflows/mutation.yml)
[![Security](https://github.com/authwerk/authwerk/actions/workflows/security.yml/badge.svg?branch=main)](https://github.com/authwerk/authwerk/actions/workflows/security.yml)
[![Coverage](https://codecov.io/gh/authwerk/authwerk/graph/badge.svg)](https://codecov.io/gh/authwerk/authwerk)
[![PHPStan](https://img.shields.io/badge/PHPStan-level%20max-brightgreen.svg)](phpstan.neon.dist)
[![PHP](https://img.shields.io/badge/PHP-%E2%89%A5%208.2-777bb4.svg?logo=php&logoColor=white)](composer.json)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

> [!IMPORTANT]
> Authwerk is in early development (milestone M1 completed: OAuth client core). APIs are not stable yet and nothing
> has been released. See the [roadmap](#roadmap).

## Why Authwerk?

PHP lacks a complete, maintained implementation of modern OAuth and OpenID Connect. Existing libraries cover small
subsets of the standards, lag behind current security best practice, or are tied to a single framework. Authwerk aims
to change that:

- **Complete** — OAuth 2.0/2.1 including PKCE, PAR, JAR, DPoP, mTLS, RAR, Token Exchange, Device Flow and Step-up;
  OpenID Connect Core, Discovery, Dynamic Registration, all logout specifications and `prompt=create`.
- **Secure by default** — a baseline profile based on [RFC 9700](https://www.rfc-editor.org/rfc/rfc9700) is always
  active. Security profiles such as OAuth 2.1 and FAPI 2.0 restrict the configuration and are verified at build time and
  at runtime. Profiles are extensible.
- **Framework-agnostic** — only PSR interfaces. Your framework does routing, sessions and user management; Authwerk does
  the protocol. Any number of independently configured clients can run in one application.
- **Verified** — every validation rule is traceable to its specification section and tested, with conformance testing
  against the OpenID Foundation suite as a goal.

## Packages

| Package | Description | Version |
|---|---|---|
| [`authwerk/jose`](packages/jose) | Backend-independent JOSE contracts: JWK, JWS, JWE, algorithm policies, key selection | [![Packagist](https://img.shields.io/packagist/v/authwerk/jose.svg)](https://packagist.org/packages/authwerk/jose) |
| [`authwerk/jose-web-token`](packages/jose-web-token) | JOSE backend based on [web-token/jwt-library](https://github.com/web-token/jwt-framework) | [![Packagist](https://img.shields.io/packagist/v/authwerk/jose-web-token.svg)](https://packagist.org/packages/authwerk/jose-web-token) |
| [`authwerk/oauth-client`](packages/oauth-client) | OAuth 2.x client: authorization code + PKCE, metadata, `private_key_jwt`, RFC 9207, revocation, introspection, security profiles | [![Packagist](https://img.shields.io/packagist/v/authwerk/oauth-client.svg)](https://packagist.org/packages/authwerk/oauth-client) |
| `authwerk/openid-connect` | OpenID Connect relying party | planned (M2) |
| `authwerk/typo3` | TYPO3 extension for frontend and backend login | planned (I1) |
| `authwerk/symfony-bundle` | Symfony bundle | planned (I2) |
| `authwerk/wordpress` | WordPress plugin | planned (I3) |

All packages are developed in this monorepository and published as read-only split repositories.

## Roadmap

| Milestone | Scope |
|---|---|
| M0 ✓ | Monorepo, CI, quality tooling, JOSE layer |
| M1 ✓ | OAuth core: metadata (RFC 8414), authorization code + PKCE, client authentication incl. `private_key_jwt`, refresh, RFC 9207, revocation, introspection, security profiles |
| M2 | OpenID Connect Core, Discovery, ID token, UserInfo, framework-free example |
| M3 | PAR, JAR, DPoP, mTLS, FAPI 2.0 |
| M4 | Device flow, client credentials, token exchange, JWT bearer, RAR, step-up |
| M5 | Dynamic registration, RP-initiated / front-channel / back-channel logout, session management, `prompt=create`, EAP ACR values |
| M6 | Conformance suite, release 1.0 |
| I1–I3 | TYPO3 (first, in parallel to M2), Symfony, WordPress |

The architecture is described in the [concept document](docs/concept/architecture.md) (German).

## Development

Requirements: PHP ≥ 8.2 with the `openssl`, `gmp` and `sodium` extensions, Composer 2.

```bash
composer install
composer check          # coding style, static analysis, tests, monorepo consistency
composer test           # all test suites
composer test:coverage  # requires pcov or Xdebug
composer mutation       # mutation testing (requires PHP ≥ 8.3 and a coverage driver)
```

See [CONTRIBUTING.md](CONTRIBUTING.md) for conventions and the pull request process.

## Security

Please do not report vulnerabilities in public issues. See [SECURITY.md](SECURITY.md).

## License

Authwerk is released under the [MIT License](LICENSE).
