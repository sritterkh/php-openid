# Claims and mapping

Claims are statements about the user — name, e-mail address, groups, roles. They come from three places:

| Source | What it usually contains | Available |
|---|---|---|
| **ID token** | subject, issuer, authentication time and level; user claims depending on the provider and scopes | always |
| **UserInfo response** | the user claims of the requested scopes (`profile`, `email`, …) | after login, unless `openid_connect.fetch_userinfo` is off |
| **Access token** | what the provider puts there for APIs — often roles and groups (Keycloak `realm_access.roles`, Microsoft Entra ID `roles`) | only for access tokens issued as JWT (RFC 9068), with `openid_connect.access_token_claims` |

## In the library

```php
use Sritterkh\OpenIdConnect\Claims\ClaimSource;

$result->claims();                                     // ID token and UserInfo combined; UserInfo takes precedence
$result->claimsFrom(ClaimSource::IdToken);             // as they are, including protocol claims
$result->claimsFrom(ClaimSource::UserInfo);
$result->claimsFrom(ClaimSource::AccessToken);         // requires access_token_claims
```

`claims()` never contains access token claims. Access tokens are meant for resource servers, so the library only reads
them when asked to, and only after it has verified what makes their claims trustworthy for the client: a signature with
an asymmetric algorithm by a key of the provider, the issuer, the expiry and the token type. The audience is not
checked — it names the resource server. Opaque, encrypted or invalid access tokens have no claims; the reason is logged.

!!! note "Microsoft Entra ID"
    Roles in access tokens for your own app registration can be read. Access tokens for Microsoft Graph cannot be
    verified by third parties and therefore have no claims.

## Claim references in the integrations

Access conditions, group and role mappings, field mappings and the claim that identifies or names the user all refer to
claims with the same syntax:

| Reference | Meaning |
|---|---|
| `groups` | ID token and UserInfo combined (UserInfo takes precedence) |
| `id_token:groups` | only the ID token |
| `userinfo:department` | only the UserInfo response |
| `access_token:roles` | only the access token |
| `access_token:realm_access.roles` | a nested claim; a claim whose name contains dots itself (a URL) takes precedence |

When a reference starts with `access_token:`, the integration turns on reading access token claims for that provider
automatically.

## Conditions and rules

A condition `claim = value` is met when the claim has the value or is a list containing it. `true`, `false` and numbers
are compared as text; the value `*` requires the claim to be present and not empty. Conditions are combined with
*any* (default) or *all*.

=== "TYPO3 (YAML)"

    ```yaml
    provisioning:
      backend:
        access:
          - { claim: 'access_token:realm_access.roles', value: typo3-editor }
        group_mapping:
          - { claim: 'access_token:resource_access.typo3.roles', value: admin, group: 4 }
        claim_mapping:
          city: 'userinfo:locality'
    ```

=== "WordPress"

    ```yaml
    provisioning:
      access:
        - { claim: 'access_token:realm_access.roles', value: wordpress }
      role_mapping:
        - { claim: 'access_token:realm_access.roles', value: wordpress-editor, role: editor }
      claim_mapping:
        meta.department: 'userinfo:department'
    ```

=== "Symfony"

    ```yaml
    sritterkh_openid:
        providers:
            keycloak:
                user_identifier_claim: preferred_username
                access:
                    rules: [{ claim: 'access_token:realm_access.roles', value: symfony }]
                roles:
                    mapping:
                        - { claim: 'access_token:realm_access.roles', value: symfony-admin, role: ROLE_ADMIN }
    ```

=== "Laravel"

    ```php
    'providers' => [
        'keycloak' => [
            'access' => ['rules' => [['claim' => 'access_token:realm_access.roles', 'value' => 'laravel']]],
            'users' => ['attributes' => ['name' => 'name', 'email' => 'email', 'department' => 'userinfo:department']],
        ],
    ],
    ```

In admin forms (TYPO3 mapping records, WordPress settings), rules are written one per line: `claim = value` for
conditions, `claim = value => target` for group and role mappings and `field = claim` for field mappings, e.g.
`access_token:realm_access.roles = editor => 4`.

## Safe defaults

- Users are identified by issuer and subject. Linking existing accounts by e-mail address is off by default and only
  uses addresses the provider marks as verified.
- Fields related to privileges — passwords, administrator flags, capabilities, mount points, tokens — can never be set
  from claims.
- E-mail addresses marked as unverified are not taken over.
