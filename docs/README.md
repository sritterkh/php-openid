# Documentation

| Document | Content |
|---|---|
| [Architecture concept](concept/architecture.md) | Package structure, configuration model, extension pipeline, security profiles, integration contract, quality and repository standards, decisions (German) |
| [`sritterkh/jose`](../packages/jose/README.md) | JOSE contracts: keys, algorithms, signatures, encryption |
| [`sritterkh/jose-web-token`](../packages/jose-web-token/README.md) | Default JOSE backend |
| [`sritterkh/oauth-client`](../packages/oauth-client/README.md) | OAuth client: quick start, configuration reference, security profiles, negotiation, security scorer, error handling |
| [`sritterkh/openid-connect`](../packages/openid-connect/README.md) | OpenID Connect relying party: authentication requests, ID token validation, UserInfo, claims, initiated login, WebFinger |
| [`sritterkh/oauth-test-kit`](../packages/oauth-test-kit/README.md) | In-process OpenID Provider and test doubles |
| [Example](../examples/plain-php/README.md) | Framework-free example application with Keycloak |
| [Feature data](features.yml) | Every feature with its specifications, conformance modules, tests and support per integration |

The website (https://sritterkh.github.io/php-openid/) is assembled by `build.py` from `site/`, the README files of the
packages and examples, `features.yml` and `conformance/README.md`: `python3 docs/build.py && mkdocs build --strict`.
When a feature is added or an integration starts to support one, update `features.yml`; the build fails when a
feature has no section on its page or names an unknown conformance module. Framework integrations also ship their
documentation in the native format of their ecosystem (see the concept, section 12.4).
