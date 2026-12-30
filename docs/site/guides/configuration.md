# Configuration

A relying party is configured either with a builder in code or from an array, which suits configuration kept in YAML
files, databases or admin forms. Both end up as the same immutable `RelyingPartyConfiguration`, and both are checked
against the active security profiles when the configuration is built.

=== "Builder"

    ```php
    use Sritterkh\OAuth\ClientAuth\AutomaticClientAuthentication;
    use Sritterkh\OAuth\Credential\{KeyReference, SecretReference};
    use Sritterkh\OAuth\Dpop\Dpop;
    use Sritterkh\OAuth\Profile\Profiles;
    use Sritterkh\OpenIdConnect\Configuration\RelyingPartyConfiguration;

    $configuration = RelyingPartyConfiguration::builder('website')
        ->issuer('https://id.example.com/realms/main')
        ->clientId('website')
        ->clientAuthentication(new AutomaticClientAuthentication(
            secret: SecretReference::environment('OIDC_CLIENT_SECRET'),
            key: KeyReference::file('/etc/oauth/website.pem'),
        ))
        ->redirectUri('https://www.example.com/auth/callback')
        ->scopes('profile', 'email')
        ->profile(Profiles::oauth21())
        ->enable(Dpop::create())
        ->defaultMaxAge(3600)
        ->postLogoutRedirectUri('https://www.example.com/logged-out')
        ->build();
    ```

=== "Array"

    ```php
    use Sritterkh\OpenIdConnect\Configuration\RelyingPartyConfiguration;

    $configuration = RelyingPartyConfiguration::fromArray('website', [
        'issuer' => 'https://id.example.com/realms/main',
        'client' => [
            'id' => 'website',
            'authentication' => [
                'method' => 'auto',
                'secret' => 'env://OIDC_CLIENT_SECRET',
                'key' => 'file:///etc/oauth/website.pem',
            ],
        ],
        'redirect_uris' => ['https://www.example.com/auth/callback'],
        'scopes' => ['profile', 'email'],
        'profiles' => ['oauth21'],
        'extensions' => ['dpop' => ['required' => true]],
        'openid_connect' => [
            'default_max_age' => 3600,
            'post_logout_redirect_uris' => ['https://www.example.com/logged-out'],
        ],
    ]);
    ```

Unknown keys are rejected, so a typo shows up right away.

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

## The schema

| Key | Content |
|---|---|
| `issuer` | the provider; its metadata is discovered and cached (`metadata_cache_ttl`) |
| `discovery`, `metadata` | `auto`, `oauth` or `openid` (default for relying parties); or static metadata for servers without discovery |
| `client.id`, `client.authentication` | client ID and authentication, see below |
| `redirect_uris` | registered redirect URIs; the first is used unless a request names another |
| `scopes` | requested scopes; `openid` is added |
| `profiles` | [security profiles](security.md): `oauth21`, `fapi2-security`, `legacy`, or your own |
| `settings` | per-client restrictions: algorithms, methods, PAR, clock skew, transaction lifetime (see the [reference](../reference/oauth-client.md#security-profiles)) |
| `extensions` | `jar` (signed request objects), `dpop`, `mtls`, and your own |
| `openid_connect` | OpenID Connect options, see below |

### Client authentication

| `method` | Credentials |
|---|---|
| `auto` (recommended) | `secret` and/or `key`; the strongest method the provider supports is negotiated |
| `private_key_jwt` | `key`, optionally `key_passphrase` and `algorithm` |
| `client_secret_jwt`, `client_secret_basic`, `client_secret_post` | `secret` |
| `tls_client_auth`, `self_signed_tls_client_auth` | a client certificate via the `mtls` extension |
| `none` | public clients (PKCE only) |

If your client is registered for exactly one method, configure that method instead of `auto`.

### OpenID Connect options

| Option | Default | Meaning |
|---|---|---|
| `fetch_userinfo` | `true` | fetch the UserInfo endpoint after login |
| `access_token_claims` | `false` | read the claims of JWT access tokens, see [claims](claims.md) |
| `default_max_age` | none | maximum age of the authentication for every login |
| `require_auth_time` | `false` | `auth_time` must be in every ID token |
| `id_token_signing_algorithm` | none | the registered `id_token_signed_response_alg` |
| `id_token_decryption` | none | `{key, key_passphrase, algorithms, content_algorithms}` for encrypted ID tokens |
| `trusted_audiences` | `[]` | audiences besides the client an ID token may contain |
| `offline_access_requires_consent` | `true` | add `prompt=consent` with `offline_access` |
| `post_logout_redirect_uris` | `[]` | registered post-logout redirect URIs |

## Secrets and keys

Configuration files contain references to secrets and keys, not the values themselves:

| Reference | Meaning |
|---|---|
| `env://OIDC_CLIENT_SECRET` | environment variable |
| `file:///run/secrets/oidc` | file; for secrets its content, for keys a JWK, JWK Set or PEM (key, certificate, bundle) |
| `plain:…` | a secret your application stores securely itself, e.g. encrypted in the database |
| `inline:{…}` | a key as JWK or PEM, stored securely by your application |

In code: `SecretReference::environment()`, `::file()`, `::plain()` and `KeyReference::file()`, `::inline()`. Implement
`KeyProvider` (in the `Environment`) to resolve your own schemes, e.g. a vault.

`$rp->publicJwks()` returns the public keys for registration at the provider or for your `jwks_uri`. It never contains
private key material.

## Several clients

Every configuration has a name (`'website'` above). One application can run any number of relying parties with
different providers, profiles and credentials, and each client gets its own cache namespace.
