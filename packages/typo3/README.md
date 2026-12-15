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
> Under development. Provider configuration, frontend and backend login are in place; the backend module and the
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

## Frontend login

Add the site set **Authwerk: OpenID Connect frontend login** (`authwerk/frontend`) to a site. Its endpoints live below
the base of the site's default language:

| Endpoint | Purpose |
|---|---|
| `_authwerk/{provider}/login?return_url=/account` | Starts the login (`&register=1` asks the provider for sign-up) |
| `_authwerk/{provider}/callback` | The redirect URI to register at the provider |
| `_authwerk/{provider}/initiate` | Login initiated by the provider (`initiate_login_uri`) |

```html
<a href="/_authwerk/company/login?return_url=/account">Sign in with Company ID</a>
```

After a failed login, users return with `authwerk_error=<code>` (e.g. `user_not_linked`, `user_disabled`,
`protocol.access_denied`) for a message on the target page. The setting `authwerk.frontend.providers` limits a site
to some providers.

How it works: the callback validates the response completely (state, PKCE, issuer, ID token, nonce) and only then
hands the result to TYPO3's own login, which creates the session — no session fixation, no password involved. Pending
logins are kept in an encrypted, HttpOnly, SameSite=Lax cookie.

## Backend login

Providers with the context `backend` appear on TYPO3's login screen as **Single sign-on**. Register
`https://<host>/typo3/authwerk/<provider>/callback` as redirect URI. After the provider's response is validated,
TYPO3's own backend login takes over: rate limiting, multi-factor authentication configured in TYPO3, and session
handling apply as usual. Users created through OpenID Connect are never administrators.

- `backend.required_acr`: require an authentication strength, e.g. `[phr]` for phishing-resistant methods
  (security keys, passkeys); backend logins without it are refused.
- Extension setting **Backend password login**: `allowed` (default), `groups` (members of backend groups marked
  "Require OpenID Connect login", also through subgroups, can no longer use passwords) or `disabled` (password logins
  are refused for everyone, and the password form is removed).

> [!CAUTION]
> With password login disabled, make sure a working backend provider exists. In an emergency, set
> `$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['authwerk']['backendPasswordLogin'] = 'allowed'` in
> `config/system/additional.php`.

### Users

Users are identified by issuer and subject, never by e-mail address alone. Per provider:

- `mode`: `create_and_link` (default), `create` or `link` (only users linked before can log in)
- `link_by_verified_email`: link an existing user with the same verified e-mail address on first login (off by default;
  enable only for providers that verify addresses and whose users you trust)
- `claim_mapping`: user fields from claims, updated on every login; privilege fields (`admin`, `usergroup`, `password`,
  …) can never be set from claims
- `group_mapping` with `group_sync: sync`: groups from claims, removed again when no longer granted

## License

MIT, see [LICENSE](LICENSE).
