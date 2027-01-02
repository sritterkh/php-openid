# Examples

The first example uses the library without a framework, the others inside five frameworks. Each integration is a
tested package you can install as it is. It also shows how to use the library in your own framework or application
(see [building a framework integration](../guides/framework-integration.md)).

| Example | What it shows | Try it locally |
|---|---|---|
| [Plain PHP](plain-php.md) | login, registration, claims, refresh, assessment in ~120 lines | http://localhost:8080 |
| [TYPO3 extension](typo3.md) | frontend and backend users, provider records, step-up, back-channel logout | http://localhost:8080 |
| [WordPress plugin (Chevalier SSO)](wordpress.md) | settings page, provisioning with roles and user meta, single logout | http://localhost:8090 |
| [Symfony bundle](symfony.md) | security authenticator, users from claims or your provider, RP-initiated logout | http://localhost:8092 |
| [Contao bundle](contao.md) | members and backend users on top of the Symfony bundle, login buttons, group mapping | http://localhost:8094 |
| [Laravel package](laravel.md) | session guard, Eloquent users linked by issuer and subject | no local installation |

The local installations start with `docker compose up -d --build` in `examples/<name>` and come with a preconfigured
Keycloak (`admin` / `admin`). They use the packages of the monorepository directly, so they are also the quickest way
to try a change. Plain PHP and TYPO3 share their ports; run one of them at a time.

## The integrations at a glance

| | TYPO3 | WordPress | Symfony | Contao | Laravel |
|---|---|---|---|---|---|
| Versions | 13 LTS, 14 | 6.8+ | 7.4, 8 | 5.7, 6 | 13 |
| Users | frontend and backend users | WordPress users | your user provider, your loader, or claims only | members and backend users | Eloquent users, or your resolver |
| Configuration | backend module, YAML | settings page, YAML/PHP | bundle configuration | bundle configuration | `config/openid.php`, environment |
| Access conditions and mapping | groups, fields | roles, fields, user meta | roles | groups, fields | attributes |
| RP-initiated logout | ✓ | ✓ | ✓ | ✓ | ✓ |
| Back- and front-channel logout | ✓ | ✓ | ✓ | ✓ | ✓ |
| Security assessment | backend module | settings page | `sritterkh:openid:assess` | `sritterkh:openid:assess` | `openid:assess` |
