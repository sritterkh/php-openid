# Protection of the authorization request

The authorization request travels through the browser. These features keep it from being read, changed or answered
by the wrong server.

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

## Pushed authorization requests { #par }

<!-- feature: par -->

The client sends the parameters of the authorization request directly to the provider and gets a `request_uri`
back. Only this reference passes the browser, so nobody can read or change the parameters on the way, and the
provider authenticates the client before the user sees anything.

PAR is used automatically when the provider advertises `pushed_authorization_request_endpoint`. Nothing changes in
your code: `authorize()` returns the redirect with the reference.

```yaml
settings:
  pushed_authorization_requests: true            # default; false turns PAR off
  require_pushed_authorization_requests: false   # true: providers without PAR are rejected
```

The FAPI 2.0 profile requires PAR.

## Signed request objects { #jar }

<!-- feature: jar -->

With the `jar` extension, the parameters of the authorization request are sent in a request object signed by the
client. The provider can check that they come from the client and were not changed.

- **by value:** the request object is sent as `request` parameter;
- **pushed:** with PAR, the request object is pushed and only its reference passes the browser (RFC 9126, section 3);
- **by reference:** the provider fetches the request object from a URL of the application (`request_uri`).

```php
use Sritterkh\Jose\Algorithm\SignatureAlgorithm;
use Sritterkh\OAuth\Credential\KeyReference;
use Sritterkh\OAuth\Jar\Jar;

$builder->enable(Jar::byValue());                       // signed with the key of private_key_jwt, or the secret
$builder->enable(Jar::byValue(KeyReference::file('/keys/jar.pem'), SignatureAlgorithm::PS256));
$builder->enable(Jar::byReference($publisher));         // the application serves the request objects
```

```yaml
extensions:
  jar: { algorithm: PS256, key: file:///keys/jar.pem }   # by value, pushed when the provider offers PAR
  # jar: { by_reference: true }                          # integrations: served by their request-object route
```

The algorithm is the strongest one the profiles, the provider (`request_object_signing_alg_values_supported`) and
the key allow. Providers that advertise `require_signed_request_object` are reported as incompatible until the
extension is enabled. For passing by reference, the integrations serve the objects themselves and list the
`request_uris` to register; with the library, `CacheRequestObjectPublisher` keeps them in a PSR-16 cache for a route
of your application, see the [reference](../reference/oauth-client.md#jwt-secured-authorization-requests-jar).

## Issuer identification { #issuer-identification }

<!-- feature: issuer-identification -->

The provider names itself in the `iss` parameter of the authorization response. The client compares it with the
issuer the transaction was started with, which defeats mix-up attacks between providers. Responses with a wrong
`iss` are always rejected; responses without `iss` are rejected when the provider advertises
`authorization_response_iss_parameter_supported`, or always with:

```yaml
settings:
  require_issuer_parameter: true
```

Error responses are checked too. Under the FAPI 2.0 profile, `iss` is required.
