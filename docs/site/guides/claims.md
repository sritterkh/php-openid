# Claims and user data

Claims are statements about the user — name, e-mail address, groups, roles. They come from three places:

| Source | What it usually contains | Available |
|---|---|---|
| **ID token** | subject, issuer, authentication time and level; user claims depending on the provider and scopes | always |
| **UserInfo response** | the user claims of the requested scopes (`profile`, `email`, …) | after login, unless `fetch_userinfo` is off |
| **Access token** | what the provider puts there for APIs — often roles and groups (Keycloak `realm_access.roles`, Microsoft Entra ID `roles`) | only for access tokens issued as JWT (RFC 9068), with `access_token_claims` |

## Reading claims

```php
$claims = $result->claims();           // ID token and UserInfo combined; UserInfo takes precedence
$claims->email();
$claims->emailVerified();              // true only if the provider asserts it
$claims->name();
$claims->get('groups');                // any claim
$claims->all();
```

`Claims` has typed accessors for all standard claims (OpenID Connect Core, section 5.1). Protocol claims (`iss`, `aud`,
`nonce`, …) are not part of it, and UserInfo can never override `sub`.

### By source

```php
use Sritterkh\OpenIdConnect\Claims\ClaimSource;

$result->claimsFrom(ClaimSource::IdToken);        // as they are, including protocol claims
$result->claimsFrom(ClaimSource::UserInfo);
$result->claimsFrom(ClaimSource::AccessToken);    // requires 'access_token_claims' => true
```

Access tokens are meant for resource servers, so the library only reads them when asked to, and only after verifying
what makes their claims trustworthy for the client: a signature with an asymmetric algorithm by a key of the provider,
the issuer, the expiry and the token type (`at+jwt` or `JWT`). The audience is not checked — it names the resource
server. Opaque, encrypted or invalid access tokens have no claims; the reason is logged. Access token claims are never
part of `claims()`.

!!! note "Microsoft Entra ID"
    Roles in access tokens for your own app registration can be read. Access tokens for Microsoft Graph cannot be
    verified by third parties and therefore have no claims.

Aggregated and distributed claims of external claims providers are resolved only for providers you trust; see
[`withClaimSourceResolver()`](../reference/openid-connect.md#userinfo-and-claims).

## Users in your application

- **Identify users by issuer and subject.** Keep a table of identities (`issuer`, `subject`, user ID). E-mail addresses
  change and can be reassigned; the subject is stable per provider.
- **Linking existing accounts by e-mail address** is a decision with consequences: whoever controls the address at the
  provider gets the account. Do it only for providers you trust, only with `emailVerified()`, and only when exactly one
  user has the address.
- **Never set privileges from claims directly** — map them with explicit rules (below), and never take passwords,
  administrator flags or tokens from claims.
- **Update profile fields at every login** if the provider is the source of truth, but ignore e-mail addresses marked as
  unverified.

## Rules on claims

For access conditions and group or role mappings configured by administrators, the
[integration kit](../reference/integration-kit.md) has building blocks with the same semantics as all integration
examples:

```php
use Sritterkh\IntegrationKit\Access\AccessRules;
use Sritterkh\IntegrationKit\Claims\ClaimSet;

$rules = AccessRules::fromArray(['match' => 'any', 'rules' => [
    ['claim' => 'access_token:realm_access.roles', 'value' => 'staff'],
    ['claim' => 'groups', 'value' => 'staff'],
]], 'access');

// Reads the claims of JWT access tokens if a rule refers to them
$protocolConfig = ClaimSet::enableAccessTokenClaims($protocolConfig, $rules->references());

$claims = ClaimSet::fromResult($result);
if (!$rules->allows($claims)) {
    // refuse the login
}
$claims->get('userinfo:department');
```

| Reference | Meaning |
|---|---|
| `groups` | ID token and UserInfo combined (UserInfo takes precedence) |
| `id_token:groups` | only the ID token |
| `userinfo:department` | only the UserInfo response |
| `access_token:roles` | only the access token |
| `access_token:realm_access.roles` | a nested claim; a claim whose name contains dots itself (a URL) takes precedence |

A condition `claim = value` is met when the claim has the value or is a list containing it; `true`, `false` and numbers
are compared as text, and `*` requires the claim to be present and not empty. `LineFormat` parses the one-rule-per-line
text format for admin forms (`claim = value`, `claim = value => target`).
