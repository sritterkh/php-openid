# Local TYPO3 installation

TYPO3 14 with the OIDC Authentication extension from this monorepository, MariaDB, the Camino theme and a
preconfigured Keycloak — for trying out frontend and backend logins by hand.

```bash
cd examples/typo3
docker compose up -d --build
docker compose logs -f typo3     # the first start installs and sets up TYPO3 (a few minutes)
```

| What | URL | Login |
|---|---|---|
| Website | http://localhost:8080/ | |
| Login page (content element of the extension) | http://localhost:8080/login | alice / alice, bob / bob |
| TYPO3 backend | http://localhost:8080/typo3/ | "Sign in with Keycloak" (alice), or admin / `Admin123!local` |
| Backend module of the extension | System › OpenID Connect | as admin |
| Keycloak administration | http://localhost:8081/admin/ | admin / admin |

## What is set up

- The extension and the libraries are installed from `packages/` as Composer path repositories (symlinks): changes in
  the monorepository are effective immediately (after `docker compose exec typo3 vendor/bin/typo3 cache:flush` for
  configuration and TCA).
- The provider `keycloak` is defined as code in `config/system/oidcauthentication.yaml` (generated from
  `docker/oidcauthentication.yaml` on the first start) for the frontend and the backend, with the profile `oauth21`.
  More providers can be added as records in the backend module.
- Keycloak realm `typo3` (`keycloak/realm-typo3.json`): client `typo3` with `client_secret_jwt`, PAR, back-channel
  logout to TYPO3, and a `groups` claim. Users: **alice** (groups `editors`, `members`) and **bob** (`members`).
- Frontend users are created in the folder "Users" with the group "Members". Only members of the Keycloak group
  `editors` (alice) may enter the backend (access condition) and get the backend group "Editors"; bob is refused there.
- TYPO3 runs in the `Development` context with error output; e-mails are discarded.

TYPO3 shares the network namespace of Keycloak, so both reach Keycloak as `http://localhost:8081` and the issuer is
the same for the browser and for TYPO3.

## Data

Everything stays in this directory and is ignored by Git:

| Path | Content |
|---|---|
| `.data/mariadb/` | database |
| `vendor/`, `public/`, `var/`, `composer.lock` | TYPO3 project |
| `config/system/settings.php`, `config/sites/` | configuration written by the setup |

Start over: `docker compose down` and remove these paths:

```bash
docker compose down
rm -rf .data vendor public var composer.lock config/sites config/system/settings.php config/system/oidcauthentication.yaml
```

The Keycloak realm is imported again on every start of an empty Keycloak container; changes made in its administration
are lost with `docker compose down`.
