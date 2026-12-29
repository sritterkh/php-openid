# Contributing

How to work on the monorepository: setup, layout, conventions and the release process.

## Ground rules

- Report vulnerabilities as described in [SECURITY.md](SECURITY.md), not in a public issue.
- Protocol rules are implemented as the RFC or OpenID specification states them, and the code and tests cite the
  section (e.g. `RFC 7515, section 4.1.11`). If the code and the specification disagree, the specification wins.
- Don't relax security checks by default. A change that does needs a good reason and goes behind an explicit opt-in,
  usually the legacy profile.

## Setup

Requirements: PHP ≥ 8.4 with `openssl`, `gmp` and `sodium`, Composer 2. For coverage and mutation testing, install
[pcov](https://github.com/krakjoe/pcov) or Xdebug.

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
docs/              architecture concept (German) and the documentation site
  site/            hand-written pages of https://sritterkh.github.io/php-openid/
  build.py         assembles the site from docs/site and the README files of packages and examples
examples/          local installations with Keycloak: plain PHP, TYPO3, WordPress, Symfony
```

The documentation site takes the reference of every package from its `README.md`, so a README has to be complete. To
preview the site:

```bash
python3 -m venv .venv && .venv/bin/pip install -r docs/requirements.txt
python3 docs/build.py && .venv/bin/mkdocs serve
```

Each package must work on its own: it has its own `composer.json`, `phpunit.xml.dist`, `README.md`, `CHANGELOG.md`
and `LICENSE`. To test a single package in isolation like CI does:

```bash
cd packages/jose
composer config repositories.monorepo '{"type": "path", "url": "../*", "options": {"symlink": false}}'
composer config minimum-stability dev && composer config prefer-stable true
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

## Backward compatibility

From 1.0 on, all packages follow [Semantic Versioning](https://semver.org/). The public API is everything that is not
marked `@internal`:

- Classes, interfaces, enums and their public methods and constants. Interfaces meant for implementation by users
  (`TransactionStore`, `KeyProvider`, `ClientAuthentication`, `SecurityProfile`, `SecurityCheck`, `Extension`, the
  pipeline contributors, `ClaimSourceResolver`, the JOSE interfaces) get no new methods in minor releases.
- `ErrorCode` values, the array configuration schema of `ClientConfiguration::fromArray()` (versioned via its `schema` key) and the TYPO3 configuration
  (YAML, site settings, TCA fields) are stable.
- Security fixes may make validation stricter in minor and patch releases; such changes are listed under "Security"
  in the changelog.
- Classes marked `@internal` (e.g. `TokenEndpoint`, `IdTokenValidator`, `UserInfoClient`) are shared between the
  packages of this repository. The packages require each other with version ranges (`^1.1`), so an older release
  of one package can be installed with a newer release of another: changes of `@internal` code must stay compatible
  with the released packages that use it, or the dependents raise their constraint (and the old ones get a
  `conflict`).

## Conformance

Changes to the libraries are tested against the OpenID Foundation conformance suite ([conformance/](conformance/README.md)).
A new deviation from the expected results fails CI; an intended one is recorded with its reason in
`conformance/src/Plans.php`.

## Releases

All packages share the version numbers of the monorepository tags, but a tag only releases the packages it changes:
those with changes since the previous tag, and those that require one of them. Documentation, tests and development
tooling do not count. `php .github/scripts/released-packages.php HEAD` lists the packages the next tag would release.
A package skipped by a release keeps its previous version, so its versions can have gaps (1.1.0, then 1.3.0).

1. Update the `CHANGELOG.md` files of the packages the tag releases. When a package needs a newer release of another
   package of the repository, raise the constraint (`"sritterkh/oauth-client": "^1.3"`) in every package requiring it;
   `vendor/bin/monorepo-builder validate` checks that they agree.
2. Tag the monorepository: `git tag v1.2.3 && git push origin v1.2.3`.
3. The split workflow pushes the tag to the split repositories of the released packages; Packagist picks it up.
4. For tags `vX.Y.Z` that release the extension, the workflow *Release TYPO3 extension* sets the version with
   [tailor](https://github.com/TYPO3/tailor) and publishes the extension `oidcauthentication` to the TYPO3 Extension Repository
   (requires the variable `TER_PUBLISH` and the secret `TYPO3_API_TOKEN` in the environment `ter`).
5. For tags that release the WordPress plugin, the workflow *WordPress release archive* attaches the archive to the
   GitHub release and deploys it to wordpress.org (variable `WORDPRESS_ORG_DEPLOY`, secrets in the environment
   `wordpress.org`). Other tags only build and test the archive.

The documentation of the TYPO3 extension (`packages/typo3-oidcauthentication/Documentation`) is rendered on docs.typo3.org from the
split repository `typo3`: register its webhook as described in
[How to document an extension](https://docs.typo3.org/m/typo3/docs-how-to-document/main/en-us/WritingDocForExtension/Webhook.html).
CI renders it with the official renderer and fails on warnings.

## Code of conduct

This project follows the [Code of Conduct](CODE_OF_CONDUCT.md).
