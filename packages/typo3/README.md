# Authwerk for TYPO3

**OpenID Connect login for TYPO3 frontend and backend users — secure by default, with pushed authorization requests,
security profiles, provider records and configuration as code.**

[![CI](https://github.com/authwerk/authwerk/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/authwerk/authwerk/actions/workflows/ci.yml)
[![Coverage](https://codecov.io/gh/authwerk/authwerk/graph/badge.svg?flag=typo3)](https://codecov.io/gh/authwerk/authwerk?flags[0]=typo3)
[![TYPO3 13](https://img.shields.io/badge/TYPO3-13%20LTS-orange.svg?logo=typo3)](https://get.typo3.org/version/13)
[![TYPO3 14](https://img.shields.io/badge/TYPO3-14-orange.svg?logo=typo3)](https://get.typo3.org/version/14)
[![Packagist Version](https://img.shields.io/packagist/v/authwerk/typo3.svg)](https://packagist.org/packages/authwerk/typo3)
[![TER](https://img.shields.io/badge/TER-authwerk-orange.svg)](https://extensions.typo3.org/extension/authwerk)
[![License](https://img.shields.io/packagist/l/authwerk/typo3.svg)](LICENSE)

Part of [Authwerk](https://github.com/authwerk/authwerk). Extension key: `authwerk`.

> [!WARNING]
> Under development. The configuration layer is in place; frontend login, backend login, the backend module and the
> full documentation (docs.typo3.org) follow.

> [!NOTE]
> This is a read-only split of the Authwerk monorepository. Please open issues and pull requests
> [there](https://github.com/authwerk/authwerk).

## Installation

```bash
composer require authwerk/typo3
```

## Providers as code

Besides provider records maintained in the backend, providers can be defined in `config/system/authwerk.yaml`:

```yaml
providers:
  company:
    title: Company login
    contexts: [frontend, backend]
    issuer: https://id.example.com/realms/main
    client:
      id: typo3
      authentication: { method: auto, secret: 'env://OIDC_CLIENT_SECRET' }
    scopes: [profile, email]
    profiles: [oauth21]
    provisioning:
      mode: create_and_link
      frontend: { storage_pid: 12, groups: [1] }
      backend: { groups: [2] }
      group_mapping:
        - { claim: groups, value: editors, backend_group: 4 }
    backend:
      required_acr: [phr]
```

## License

MIT, see [LICENSE](LICENSE).
