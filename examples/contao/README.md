# Local Contao installation

Contao 6 with the OpenID Connect bundle from this monorepository, MariaDB and a preconfigured Keycloak. Use it to try
member and backend logins, group mapping and logout by hand. It uses its own ports, so it can run alongside the other
examples.

```bash
cd examples/contao
docker compose up -d --build
docker compose logs -f contao     # the first start installs and sets up Contao (a few minutes)
```

| What | URL | Login |
|---|---|---|
| Website | http://localhost:8094/ | |
| Login page (content element "OpenID Connect login") | http://localhost:8094/login | alice / alice, bob / bob, carol / carol |
| Page for members only | http://localhost:8094/members | |
| Contao backend | http://localhost:8094/contao | "Sign in with Local Keycloak" (alice), or admin / `Admin123!local` |
| Keycloak administration | http://localhost:8095/admin/ | admin / admin |

## What is set up

- Contao (managed edition), the bundle and the libraries are installed with Composer; the bundle and the libraries come
  from `packages/` as path repositories (symlinks), so changes in the monorepository are effective immediately (after
  `docker compose exec contao php vendor/bin/contao-console cache:clear` for configuration).
- `config/config.yaml`: the provider `keycloak` (profile `oauth21`) and how members and backend users sign in.
- `docker/configure.php` creates a theme, the pages "Home", "Login" and "Members" (protected), the member group
  "Members" and the user group "Editors" (articles module).
- Keycloak realm `contao` (`keycloak/realm-contao.json`): client `contao` with `client_secret_jwt` and PAR. Keycloak
  puts realm roles only into the access token, so the configuration refers to them as
  `access_token:realm_access.roles`:

  | User | Realm roles | Website | Backend |
  |---|---|---|---|
  | alice | `contao-member`, `contao-editor` | member, group "Members" | user, group "Editors" |
  | bob | `contao-member` | member, group "Members" | refused |
  | carol | none | refused | refused |

  The claim `locality` is only in the UserInfo response and becomes the member's city (`userinfo:locality`).
- Logging out of the website or the backend also ends the session at Keycloak. The other direction works too: the
  client has a back-channel logout URL, so ending the session in Keycloak (account console, or "Sessions" in the
  administration) ends the Contao logins of that session with their next request.
- The backend module "User accounts › OpenID Connect" lists the linked identities (log in as admin).

Contao shares the network namespace of Keycloak, so both reach Keycloak as `http://localhost:8095` and the issuer is
the same for the browser and for Contao.

## Data

Everything stays in this directory and is ignored by Git: `.data/mariadb/` (database), `vendor/`, `public/`, `var/`,
`assets/`, `files/`, `system/`, `bin/`, `.env*` and `composer.lock` (Contao project). Start over:

```bash
docker compose down
rm -rf .data vendor public var assets files system templates bin contao-manager .env .env.local composer.lock
```
