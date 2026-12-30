# Claims and user data

Claims are statements about the user: name, e-mail address, groups, roles and so on. There are three sources:

| Source | What it usually contains | Available |
|---|---|---|
| ID token | subject, issuer, authentication time and level; user claims depending on the provider and scopes | always |
| UserInfo response | the user claims of the requested scopes (`profile`, `email`, …) | after login, unless `fetch_userinfo` is off |
| Access token | whatever the provider puts there for APIs, often roles and groups (Keycloak `realm_access.roles`, Microsoft Entra ID `roles`) | only for access tokens issued as JWT (RFC 9068), with `access_token_claims` |

??? info "Variables in the examples"
    The examples are complete except for these objects, which you create once:

    | Variable | What it is |
    |---|---|
    | `$rp` | the `RelyingParty`, set up as in [getting started](../getting-started.md#1-the-relying-party-bootstrapphp) |
    | `$builder` | `RelyingPartyConfiguration::builder('website')` (or `ClientConfiguration::builder()`) before `->build()` |
    | `$environment` | the `Environment` with the PSR services, see [installation](../installation.md#the-environment) |
    | `$psr7ServerRequest` | the incoming request as PSR-7, see [installation](../installation.md#the-incoming-request) |
    | `$transactionStore` | where pending logins are kept, e.g. `new ArrayTransactionStore($_SESSION)` |
    | `$requestFactory`, `$responseFactory` | PSR-17 factories, e.g. `new Psr17Factory()` of nyholm/psr7 |
    | `$result` | the `AuthenticationResult` returned by `$rp->handleCallback()` |
    | `$tokens` | a `TokenSet`, e.g. `$result->tokens` |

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

Access tokens are meant for resource servers. The library only reads them when you ask it to, and only after checking
what makes their claims trustworthy for the client: a signature with an asymmetric algorithm by a key of the provider,
the issuer, the expiry and the token type (`at+jwt` or `JWT`). The audience isn't checked because it names the
resource server. Opaque, encrypted or invalid access tokens yield no claims, and the reason is logged. Access token
claims never end up in `claims()`.

!!! note "Microsoft Entra ID"
    Roles in access tokens for your own app registration can be read. Access tokens for Microsoft Graph can't be
    verified by third parties, so they yield no claims.

Aggregated and distributed claims from external claims providers are only resolved for providers you trust; see
[`withClaimSourceResolver()`](../reference/openid-connect.md#userinfo-and-claims).

## Users in your application

- Identify users by issuer and subject, and keep a table of identities (`issuer`, `subject`, user ID). E-mail addresses
  change and can be reassigned, while the subject stays the same per provider.
- Think twice before linking existing accounts by e-mail address: whoever controls the address at the provider gets the
  account. Only do it for providers you trust, only with `emailVerified()`, and only when exactly one user has the
  address.
- Don't derive privileges from claims directly. Map them with explicit rules (below), and never take passwords,
  administrator flags or tokens from claims.
- If the provider is the source of truth, update profile fields at every login. Ignore e-mail addresses marked as
  unverified, though.

## Rules on claims

Access conditions and group or role mappings that administrators configure can be built with the
[integration kit](../reference/integration-kit.md). All integration examples use it, so the rules behave the same
everywhere:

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

A condition `claim = value` is met when the claim has that value or is a list containing it. `true`, `false` and
numbers are compared as text; `*` means the claim has to be present and not empty. `LineFormat` parses the text format
for admin forms, one rule per line (`claim = value`, `claim = value => target`).
