# ID tokens and claims

How the client checks the ID token and where the claims about the user come from. The guide
[claims and user data](../guides/claims.md) covers what to do with them in your application.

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

## ID token validation { #id-token-validation }

<!-- feature: id-token-validation -->

Every ID token, also after a refresh, is validated before any claim is used:

- signature with the provider's keys, which are reloaded when the provider rotates them; only asymmetric algorithms
  unless the profiles allow HMAC, never `alg: none`;
- `typ` absent or `JWT`, so logout tokens, access tokens or DPoP proofs can't be passed off as ID tokens;
- `iss`, `sub`, `aud` (no untrusted additional audiences), `azp`, `exp`, `iat` and `nbf` with clock skew;
- `nonce`, `auth_time` with `max_age`, a required `acr`, `at_hash`;
- after a refresh, the same `iss`, `sub`, `aud`, `azp` and `auth_time` as the original token.

Nothing has to be configured. These options narrow it down:

```yaml
openid_connect:
  id_token_signing_algorithm: PS256      # the registered id_token_signed_response_alg
  trusted_audiences: [api]               # audiences besides the client an ID token may contain
settings:
  token_signing_algorithms: [PS256, ES256]
  max_clock_skew: 30
```

Failures raise `InvalidIdTokenException` with a reason for the log.

## Encrypted ID tokens { #encrypted-id-token }

<!-- feature: encrypted-id-token -->

Providers can encrypt ID tokens (and UserInfo responses) to the client, so the claims are not readable in the
browser or in logs. Once decryption is configured, unencrypted ID tokens are rejected; without it, encrypted ones are.

```yaml
openid_connect:
  id_token_decryption:
    key: file:///etc/oauth/encryption.pem
    key_passphrase: env://ENC_PASS
    algorithms: [RSA-OAEP-256, ECDH-ES]
    content_algorithms: [A256GCM]
```

`$rp->publicJwks()` includes the public encryption key for registration. In the integrations, this works in the
provider configuration (YAML or code providers), not in the admin forms.

## UserInfo { #userinfo }

<!-- feature: userinfo -->

After the login, the client fetches the UserInfo endpoint with the access token in the `Authorization` header. Signed
responses (`application/jwt`) are verified, encrypted ones decrypted with the keys of `id_token_decryption`. The
`sub` of the response must match the ID token, and UserInfo never overrides protocol claims.

```php
$result->claims();                              // ID token and UserInfo combined
$rp->userInfo($tokens, $idToken);               // fetch again later
```

```yaml
openid_connect:
  fetch_userinfo: true         # false: only the claims of the ID token
```

To protect the claims end to end, register `userinfo_signed_response_alg` for the client at the provider.

## Aggregated and distributed claims { #aggregated-claims }

<!-- feature: aggregated-claims -->

Claims that come from another claims provider, either signed and embedded (aggregated) or to be fetched with a token
(distributed). They are only resolved for claims providers you trust, and their signatures are checked with the keys
you name:

```php
use Sritterkh\OAuth\Jwks\KeySetProvider;
use Sritterkh\OAuth\Jwks\RemoteKeySetProvider;
use Sritterkh\OpenIdConnect\Claims\ClaimSourceResolver;

$rp = $rp->withClaimSourceResolver(new class implements ClaimSourceResolver {
    public function keysFor(string $issuer): ?KeySetProvider
    {
        return $issuer === 'https://bank.example' ? new RemoteKeySetProvider('https://bank.example/jwks', $environment) : null;
    }
});
```

Unresolved sources are dropped.

## Claims of JWT access tokens { #access-token-claims }

<!-- feature: access-token-claims -->

Some providers put roles and groups only into the access token (Keycloak `realm_access.roles`, Microsoft Entra ID
`roles`). With `access_token_claims`, access tokens issued as JWT are read after login and refresh. The client checks
what makes their claims trustworthy for it: a signature with an asymmetric algorithm by a key of the provider, `iss`,
`exp`, `nbf` and `typ` (`at+jwt` or `JWT`). The audience is not checked, because it names the resource server.
Opaque, encrypted or invalid access tokens yield no claims, and the reason is logged.

```yaml
openid_connect:
  access_token_claims: true
```

```php
use Sritterkh\OpenIdConnect\Claims\ClaimSource;

$result->claimsFrom(ClaimSource::AccessToken)->get('realm_access');
```

The integrations turn it on by themselves as soon as a rule or mapping refers to `access_token:…`.

## Claims by source { #claims-by-source }

<!-- feature: claims-by-source -->

`claims()` combines the ID token and UserInfo, with UserInfo taking precedence. Rules that must rely on one source
can name it:

| Reference | Meaning |
|---|---|
| `groups` | ID token and UserInfo combined |
| `id_token:groups` | only the ID token |
| `userinfo:department` | only the UserInfo response |
| `access_token:realm_access.roles` | only the access token; nested claims with dots |

```php
use Sritterkh\IntegrationKit\Claims\ClaimSet;
use Sritterkh\OpenIdConnect\Claims\ClaimSource;

$result->claimsFrom(ClaimSource::IdToken);
ClaimSet::fromResult($result)->get('access_token:realm_access.roles');   // integration kit
```

All integrations accept these references in their access conditions and mappings.
