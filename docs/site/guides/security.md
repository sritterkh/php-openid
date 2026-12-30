# Security

The defaults are safe without any configuration. Profiles and settings only make them stricter.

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

## Always on

The `baseline` profile follows the OAuth 2.0 Security Best Current Practice ([RFC 9700](https://www.rfc-editor.org/rfc/rfc9700))
and is active unless a client explicitly chooses `legacy`:

- PKCE with S256 for every authorization request; state and nonce with 256 bits of entropy.
- TLS for all endpoints and redirect URIs (loopback addresses excepted).
- Only asymmetric signature algorithms for tokens from the server; `alg: none` is never accepted.
- Issuer identification ([RFC 9207](https://www.rfc-editor.org/rfc/rfc9207)) whenever the server advertises it, and
  mix-up protection: a transaction remembers the issuer it was started with.
- Pushed authorization requests ([RFC 9126](https://www.rfc-editor.org/rfc/rfc9126)) whenever the server offers them.
- Complete ID token validation, also of refreshed ID tokens; replay protection for logout tokens and DPoP nonces.
- Tokens, codes, secrets and assertions are never logged.

## Security profiles

Profiles restrict what a client may be configured to do and what it accepts at runtime. They are checked when the
configuration is built, when the provider metadata is loaded, and when responses arrive.

| Profile | Purpose |
|---|---|
| `baseline` | RFC 9700, the default |
| `oauth21` | OAuth 2.1: PKCE must be advertised by the server |
| `fapi2-security` | FAPI 2.0 Security Profile: PAR, `private_key_jwt` or mutual TLS, sender-constrained tokens (DPoP or mTLS), PS256/ES256/EdDSA |
| `legacy` | explicit opt-out for providers that cannot meet current best practice |

When profiles are combined, the strictest rule wins. Your own profiles (a corporate policy, for example) extend the
built-in ones; see [custom profiles](../reference/oauth-client.md#custom-profiles).

```php
use Sritterkh\OAuth\ClientAuth\PrivateKeyJwt;
use Sritterkh\OAuth\Credential\KeyReference;
use Sritterkh\OAuth\Dpop\Dpop;
use Sritterkh\OAuth\Profile\Profiles;

$builder->profile(Profiles::fapi2Security())
    ->clientAuthentication(new PrivateKeyJwt(KeyReference::file('/keys/client.json')))
    ->enable(Dpop::create());
```

## Negotiation

After discovery, the client picks the strongest options supported by the configuration, the profiles, the credentials
and the provider. That covers the client authentication method, the assertion algorithm, the PKCE method, issuer
identification and PAR.

```php
$rp->oauth->context->negotiated()->describe();   // what was chosen
```

## Assessment

The security assessment rates the configuration, the provider and the negotiated result. You get a grade from A to F,
a score, and findings with recommendations and references to the specifications. Admin interfaces and deployment
pipelines can both use it:

```php
$report = $rp->assessSecurity();
$report->grade();                                   // "A" … "F"
foreach ($report->issues() as $finding) {           // worst first
    echo $finding->subject, ': ', $finding->message, ' → ', $finding->recommendation, "\n";
}
$report->findingsFor('client.authentication');      // show next to a form field
```

Finding IDs are stable and suitable as translation keys. Add your own checks with `withCheck()`;
`OptionRatings` annotates select options in forms.

## Stronger protection

| Feature | What it protects | |
|---|---|---|
| DPoP (RFC 9449) | binds tokens to a key of the client, so stolen tokens can't be used | [reference](../reference/oauth-client.md#sender-constrained-tokens-with-dpop) |
| Mutual TLS (RFC 8705) | client authentication with certificates; certificate-bound tokens | [reference](../reference/oauth-client.md#mutual-tls) |
| JAR (RFC 9101) | signed authorization requests, by value or by reference | [reference](../reference/oauth-client.md#jwt-secured-authorization-requests-jar) |
| Encrypted ID tokens | confidentiality of the claims in the browser | `openid_connect.id_token_decryption` |
| Signed UserInfo | end-to-end integrity of the claims | registered `userinfo_signed_response_alg` |

## Reporting vulnerabilities

Please report security issues privately, as described in the
[security policy](https://github.com/sritterkh/php-openid/security/policy).
