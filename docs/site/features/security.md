# Security profiles and assessment

Profiles restrict what a client may be configured to do and what it accepts at runtime. They are checked when the
configuration is built, when the provider metadata is loaded and when responses arrive. When profiles are combined,
the strictest rule wins. The guide [security](../guides/security.md) has the overview.

```yaml
profiles: [oauth21]           # baseline is always active unless legacy is chosen
settings:                     # tighten single rules per client
  token_signing_algorithms: [PS256, ES256]
  require_pushed_authorization_requests: true
```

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

## Security best current practice { #baseline }

<!-- feature: baseline -->

The `baseline` profile follows RFC 9700 and is active unless a client explicitly chooses `legacy`:

- PKCE with S256 for every authorization request;
- TLS for all endpoints and redirect URIs (loopback addresses excepted);
- only asymmetric signature algorithms for tokens from the provider, never `alg: none`;
- issuer identification whenever the provider advertises it, and PAR whenever it offers it;
- at most 120 seconds of clock skew.

`legacy` is an explicit opt-out for providers that can't meet current practice (for example HMAC-signed ID tokens).
The security assessment rates it accordingly.

## OAuth 2.1 { #oauth21 }

<!-- feature: oauth21 -->

Like `baseline`, and the provider must advertise PKCE (`code_challenge_methods_supported` with `S256`), so a provider
that would ignore the challenge is rejected.

```yaml
profiles: [oauth21]
```

## FAPI 2.0 Security Profile { #fapi2 }

<!-- feature: fapi2 -->

For high-security deployments such as open banking:

- PAR and issuer identification are required;
- client authentication with `private_key_jwt` or mutual TLS;
- sender-constrained tokens with DPoP or certificate-bound tokens;
- only PS256, ES256 and EdDSA.

```php
use Sritterkh\OAuth\ClientAuth\PrivateKeyJwt;
use Sritterkh\OAuth\Credential\KeyReference;
use Sritterkh\OAuth\Dpop\Dpop;
use Sritterkh\OAuth\Profile\Profiles;

$builder->profile(Profiles::fapi2Security())
    ->clientAuthentication(new PrivateKeyJwt(KeyReference::file('/keys/client.json')))
    ->enable(Dpop::create());
```

```yaml
profiles: [fapi2-security]
client: { id: bank-app, authentication: { method: private_key_jwt, key: file:///keys/client.json } }
extensions: { dpop: { required: true } }
```

A configuration that doesn't meet the profile fails when it is built, with the rule it violates.

Your own profiles, such as a corporate policy, extend the built-in ones; see
[custom profiles](../reference/oauth-client.md#custom-profiles).

## Security assessment { #assessment }

<!-- feature: assessment -->

Rates the configuration, the provider and what was negotiated: a grade from A to F, a score, and findings with
recommendations and references to the specifications. Finding IDs are stable and work as translation keys.

```php
$report = $rp->assessSecurity();
$report->grade();                              // "A" … "F"
foreach ($report->issues() as $finding) {      // worst first
    echo $finding->subject, ': ', $finding->message, ' → ', $finding->recommendation, "\n";
}
$report->findingsFor('client.authentication'); // show next to a form field
```

The integrations show the assessment in their admin interface or print it with a console command; `--min-grade`
lets a deployment pipeline fail on a weak configuration.
