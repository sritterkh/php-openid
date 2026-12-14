# Contributing to Authwerk

Thank you for helping to make OAuth and OpenID Connect in PHP better! This document explains how to work on the
monorepository.

## Ground rules

- **Security first.** If you find a vulnerability, follow [SECURITY.md](SECURITY.md) instead of opening an issue.
- **Specifications are the source of truth.** Every protocol rule is implemented as written in the relevant RFC or
  OpenID specification and referenced in the code and the tests (e.g. `RFC 7515, section 4.1.11`).
- **No weakening defaults.** Changes that relax a security check need a strong rationale and belong behind an explicit
  opt-in (usually the legacy profile).

## Setup

Requirements: PHP ≥ 8.2 with `openssl`, `gmp` and `sodium`, Composer 2. For coverage and mutation testing, install
[pcov](https://github.com/krakjoe/pcov) or Xdebug; mutation testing requires PHP ≥ 8.3.

```bash
composer install
composer check
```

| Command | Purpose |
|---|---|
| `composer check` | Everything CI checks except mutation testing |
| `composer cs:check` / `composer cs:fix` | Coding style (PER-CS 2.0 plus project rules) |
| `composer phpstan` | Static analysis at the highest level |
| `composer test` | All test suites |
| `composer test:coverage` | Coverage report in `build/coverage` |
| `composer mutation` | Mutation testing with Infection |
| `composer monorepo:validate` | Consistent dependency versions across packages |

The PHP CS Fixer scripts set `PHP_CS_FIXER_IGNORE_ENV=1`, so they also run on PHP versions the fixer does not
officially support yet. CI runs them on a supported version.

## Repository layout

```
packages/<name>/   one Composer package each, split into its own read-only repository
  src/             production code (PSR-4)
  tests/           PHPUnit tests, runnable inside the package directory
docs/              documentation and the architecture concept
tools/             isolated installations of tools with diverging requirements
```

Each package must work on its own: it has its own `composer.json`, `phpunit.xml.dist`, `README.md`, `CHANGELOG.md`
and `LICENSE`. To test a single package in isolation like CI does:

```bash
cd packages/jose
composer config repositories.authwerk '{"type": "path", "url": "../*", "options": {"symlink": false}}'
COMPOSER_ROOT_VERSION=dev-main composer update
vendor/bin/phpunit
git checkout composer.json
```

## Coding conventions

- `declare(strict_types=1);` everywhere; classes are `final` unless designed for extension.
- Value objects are immutable. Public API is everything not marked `@internal`.
- Exceptions implement the package's marker interface and never contain secrets or key material.
- Tests use attributes (`#[Test]`, `#[CoversClass]`, `#[DataProvider]`); every test declares what it covers.
- Prefer official test vectors from the specifications over self-generated data where they exist.

## Commits and pull requests

- Use [Conventional Commits](https://www.conventionalcommits.org/) (`feat(jose): …`, `fix(oauth-client): …`).
- Keep pull requests focused; add or update tests and the package `CHANGELOG.md`.
- All checks must pass. Branch protection on `main` requires the status check **CI passed**, which aggregates coding
  style, static analysis, coverage and the per-package test matrix, plus **Workflow analysis (zizmor)** and
  **Composer audit**.

## Code of conduct

This project follows the [Code of Conduct](CODE_OF_CONDUCT.md).
