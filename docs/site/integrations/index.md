# Integrations

The integrations bring login with OpenID Connect to applications without writing protocol code. They share the
provider schema of the library, the [claim references](../concepts/claims.md), the security assessment and the
building blocks of [`sritterkh/integration-kit`](../library/integration-kit.md).

| | [TYPO3](typo3.md) | [WordPress](wordpress.md) | [Symfony](symfony.md) | [Laravel](laravel.md) |
|---|---|---|---|---|
| Versions | 13 LTS, 14 | 6.8+ | 7.4, 8 | 13 |
| Package | `sritterkh/typo3-oidcauthentication` | `sritterkh/wordpress-oidcauthentication` | `sritterkh/symfony-bundle` | `sritterkh/laravel-openid` |
| Users | frontend and backend users | WordPress users | your user provider, your loader, or claims only | Eloquent users, or your resolver |
| Configuration | backend module, YAML | settings page, YAML/PHP | bundle configuration | `config/openid.php`, environment |
| Provisioning | create and/or link, groups, fields | create and/or link, roles, fields, user meta | roles from claims | create and/or link, attributes |
| Access conditions | ✓ | ✓ | ✓ | ✓ |
| RP-initiated logout | ✓ | ✓ | ✓ | ✓ |
| Back- and front-channel logout | ✓ | ✓ | — | — |
| Step-up (`acr`) | ✓ (backend) | — | — | — |
| Security assessment | backend module | settings page | `sritterkh:openid:assess` | `openid:assess` |
| Try it | [examples/typo3](../examples.md#typo3) | [examples/wordpress](../examples.md#wordpress) | [examples/symfony](../examples.md#symfony) | — |

More integrations are planned: Contao, Shopware, Drupal, Mautic, Magento, Matomo and Nextcloud.
