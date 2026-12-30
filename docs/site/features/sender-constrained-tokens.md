# Sender-constrained tokens

Whoever obtains a bearer token can use it. Sender-constrained tokens are bound to a key or certificate of the client,
so a stolen token is useless without it.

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

## DPoP { #dpop }

<!-- feature: dpop -->

The client proves possession of a key pair with a signed proof in every token request and every call to a resource
server. The provider binds the tokens to the public key.

```php
use Sritterkh\OAuth\Credential\KeyReference;
use Sritterkh\OAuth\Dpop\Dpop;

$builder->enable(Dpop::create());                                      // new key pair per authorization
$builder->enable(Dpop::withKey(KeyReference::file('/keys/dpop.json'))); // one key for all tokens
$builder->enable(Dpop::optional());                                    // bearer tokens where the server lacks DPoP

// calls to resource servers add "Authorization: DPoP …" and the proof
$response = $rp->oauth->resources()->send($request, $tokens);
```

```yaml
extensions:
  dpop: { required: true }       # false: bearer tokens where the provider lacks DPoP
```

- The authorization code is bound to the key with `dpop_jkt`, so only the client that started the authorization can
  redeem it.
- Nonces of the provider and of resource servers are handled transparently (one repetition).
- Responses that aren't DPoP-bound are rejected unless the extension is optional.
- The private key travels with the `TokenSet`; store token sets as confidentially as the tokens.

The integrations only use the tokens for the login, so DPoP protects the code redemption there. It matters most when
you keep the `TokenSet` for API calls.

## Certificate-bound tokens { #mtls-bound-tokens }

<!-- feature: mtls-bound-tokens -->

With the `mtls` extension, the client presents a TLS client certificate to the provider and to resource servers, and
the provider binds the tokens to it. The certificate can also authenticate the client
([`tls_client_auth`](client-authentication.md#tls-client-auth)), but token binding works with any client
authentication.

```yaml
extensions:
  mtls: { certificate: /etc/oauth/client.crt, key: /etc/oauth/client.key, passphrase: env://TLS_PASS }
```

With the library, pass an HTTP client configured with the certificate:

```php
use Sritterkh\OAuth\Mtls\Mtls;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;

$builder->enable(Mtls::withClient(new Psr18Client(HttpClient::create([
    'local_cert' => '/etc/oauth/client.crt',
    'local_pk' => '/etc/oauth/client.key',
]))));
```

The provider's `mtls_endpoint_aliases` are applied automatically (RFC 8705, section 5). The integrations build the
HTTP client from the `mtls` options themselves.
