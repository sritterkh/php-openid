# Configuration

Clients are configured with a builder in code, or from arrays — the format used by YAML files, databases, admin forms
and all integrations. Unknown keys are rejected, so typos do not go unnoticed.

```php
use Sritterkh\OpenIdConnect\Configuration\RelyingPartyConfiguration;

$configuration = RelyingPartyConfiguration::fromArray('website', [
    'issuer' => 'https://id.example.com/realms/main',
    'client' => [
        'id' => 'website',
        'authentication' => ['method' => 'auto', 'secret' => 'env://OIDC_CLIENT_SECRET'],
    ],
    'redirect_uris' => ['https://www.example.com/auth/callback'],
    'scopes' => ['profile', 'email'],
    'profiles' => ['oauth21'],
    'settings' => ['max_clock_skew' => 30],
    'extensions' => [
        'jar' => ['key' => 'file:///etc/oauth/client.pem'],   // signed request objects
        'dpop' => ['required' => true],                       // sender-constrained tokens
    ],
    'openid_connect' => [
        'fetch_userinfo' => true,
        'access_token_claims' => false,
        'default_max_age' => null,
    ],
]);
```

| Key | Content | Reference |
|---|---|---|
| `issuer`, `discovery`, `metadata` | the server; discovery `auto`, `oauth` or `openid`, or static metadata | [oauth-client](../library/oauth-client.md#configuration-from-arrays) |
| `client.authentication` | `auto`, `none`, `client_secret_basic`, `client_secret_post`, `client_secret_jwt`, `private_key_jwt`, `tls_client_auth`, `self_signed_tls_client_auth` | [oauth-client](../library/oauth-client.md#configuration-from-arrays) |
| `profiles`, `settings` | security profiles and per-client restrictions | [security profiles](../library/oauth-client.md#security-profiles) |
| `extensions` | `jar`, `dpop`, `mtls`, and your own extensions | [DPoP](../library/oauth-client.md#sender-constrained-tokens-with-dpop), [mTLS](../library/oauth-client.md#mutual-tls), [JAR](../library/oauth-client.md#jwt-secured-authorization-requests-jar) |
| `openid_connect` | ID token, UserInfo, claims and logout options | [openid-connect](../library/openid-connect.md#configuration-from-arrays) |

## Secret and key references

| Reference | Meaning |
|---|---|
| `env://OIDC_CLIENT_SECRET` | environment variable |
| `file:///run/secrets/oidc` | file (secrets: content; keys: JWK, JWK Set or PEM) |
| `plain:…` | a secret the application stores securely itself |
| `inline:{…}` | a key as JWK or PEM, stored securely by the application |

Implement `KeyProvider` to connect a vault. The integrations add their own schemes for secrets encrypted in the
database (`typo3-encrypted://`, `wp-encrypted://`).

## In the integrations

Every integration takes the same schema for its providers and adds a few keys of its own — titles, which users may sign
in, how users are created and mapped:

| Integration | Where |
|---|---|
| TYPO3 | provider records in the backend module, or `config/system/oidcauthentication.yaml` |
| WordPress | *Settings › OpenID Connect*, or a YAML/PHP file named by `OIDCAUTHENTICATION_CONFIG` |
| Symfony | `config/packages/sritterkh_openid.yaml` |
| Laravel | `config/openid.php`, or `OPENID_ISSUER`, `OPENID_CLIENT_ID`, `OPENID_CLIENT_SECRET` |
