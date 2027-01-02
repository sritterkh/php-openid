# Local WordPress installation

WordPress 7 with the Chevalier SSO plugin (Chevalier SSO for OpenID Connect) from this monorepository, MariaDB and a preconfigured
Keycloak, to try logins, role mapping and logout by hand. The ports differ from `examples/typo3`, so both can run at the
same time.

```bash
cd examples/wordpress
docker compose up -d --build
docker compose logs -f wordpress     # the first start installs and sets up WordPress (a minute or two)
```

| What | URL | Login |
|---|---|---|
| Website | http://localhost:8090/ | |
| Login page with the Keycloak button | http://localhost:8090/wp-login.php | alice / alice, bob / bob, carol / carol |
| Page with the login shortcode | http://localhost:8090/members/ | |
| Settings of the plugin | Settings › OpenID Connect | admin / `Admin123!local` |
| Keycloak administration | http://localhost:8091/admin/ | admin / admin |

## What is set up

- WordPress (`roots/wordpress`), the plugin and the libraries are installed with Composer; the plugin and the libraries
  come from `packages/` as path repositories (symlinks), so changes in the monorepository are effective immediately.
  `wp-config.php` loads `vendor/autoload.php`, like on a Composer-managed site.
- The provider `keycloak` is defined as code in `oidcauthentication.yaml` (constant `OIDCAUTHENTICATION_CONFIG` in
  `wp-config.php`), with the profile `oauth21`. With `OIDCAUTHENTICATION_AS_CODE: "0"` in `docker-compose.yml`
  (and `docker compose up -d`), providers are maintained on the settings page instead.
- Keycloak realm `wordpress` (`keycloak/realm-wordpress.json`): client `wordpress` with `client_secret_jwt`, PAR and
  back-channel logout to WordPress. Keycloak puts realm roles only into the access token, so the provider refers to
  them as `access_token:realm_access.roles`:

  | User | Realm roles | Result |
  |---|---|---|
  | alice | `wordpress`, `wordpress-editor` | signs in, role Editor |
  | bob | `wordpress` | signs in, role Subscriber |
  | carol | none | refused (access condition) |

  The claim `department` is only in the UserInfo response and is stored as user meta (`userinfo:department`).
- WP-CLI is available: `docker compose exec wordpress wp --allow-root user list`. Errors and the log of the plugin
  are in `wordpress/wp-content/debug.log`.

WordPress shares the network namespace of Keycloak, so both reach Keycloak as `http://localhost:8091` and the issuer is
the same for the browser and for WordPress.

## Data

Everything stays in this directory and is ignored by Git: `.data/mariadb/` (database), `vendor/`, `wordpress/` and
`composer.lock` (WordPress project). Start over:

```bash
docker compose down
rm -rf .data vendor wordpress composer.lock
```

The Keycloak realm is imported again on every start of an empty Keycloak container; changes made in its administration
are lost with `docker compose down`.
