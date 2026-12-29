# Local Symfony application

A minimal Symfony 8 application with the OpenID Connect bundle from this monorepository and a preconfigured Keycloak,
to try login, role mapping and logout by hand. Users are created from the claims and only live in the session, so
there is no database. The ports differ from `examples/typo3` and `examples/wordpress`, so all of them can run at the
same time.

```bash
cd examples/symfony
docker compose up -d --build
docker compose logs -f symfony     # the first start installs the application (a minute)
```

| What | URL | Login |
|---|---|---|
| Application | http://localhost:8092/ | alice / alice, bob / bob, carol / carol |
| Page for signed-in users (claims, roles) | http://localhost:8092/account | |
| Page for `ROLE_ADMIN` | http://localhost:8092/admin | |
| Keycloak administration | http://localhost:8093/admin/ | admin / admin |

## What is set up

- The bundle and the libraries come from `packages/` as Composer path repositories (symlinks); changes in the
  monorepository are effective immediately (configuration changes after
  `docker compose exec symfony php bin/console cache:clear`).
- `config/packages/sritterkh_openid.yaml`: the provider `keycloak` with the profile `oauth21`, the access condition and
  the role mapping. `config/packages/security.yaml`: the firewall with the authenticator `openid`, users from claims
  (`sritterkh_openid.user_loader.claims`) and logout, which also ends the session at Keycloak.
- Keycloak realm `symfony` (`keycloak/realm-symfony.json`): client `symfony` with `client_secret_jwt` and PAR. Keycloak
  puts realm roles only into the access token, so the bundle refers to them as `access_token:realm_access.roles`:

  | User | Realm roles | Result |
  |---|---|---|
  | alice | `symfony`, `symfony-admin` | signs in, `ROLE_USER` and `ROLE_ADMIN` |
  | bob | `symfony` | signs in, `ROLE_USER` |
  | carol | none | refused (access condition) |

- Check the configuration: `docker compose exec symfony php bin/console sritterkh:openid:assess`.

The application shares the network namespace of Keycloak, so both reach Keycloak as `http://localhost:8093` and the
issuer is the same for the browser and for the application.

## Data

`vendor/`, `var/` and `composer.lock` stay in this directory and are ignored by Git. Start over:

```bash
docker compose down
rm -rf vendor var composer.lock
```
