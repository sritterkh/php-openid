# Client authentication

How the client proves its identity at the token endpoint and the other endpoints of the provider. In the array
configuration, the method is set in `client.authentication`:

```yaml
client:
  id: website
  authentication:
    method: auto            # auto | none | client_secret_basic | client_secret_post | client_secret_jwt
                            # | private_key_jwt | tls_client_auth | self_signed_tls_client_auth
    secret: env://OIDC_CLIENT_SECRET
    key: file:///etc/oauth/website.pem
```

Without `method`, the client negotiates (`auto`) when a `secret` or a `key` is given, and is a public client
otherwise. If your client is registered at the provider for exactly one method, name that method.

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

## Client secret { #client-secret }

<!-- feature: client-secret -->

The secret goes to the token endpoint in the `Authorization` header (`client_secret_basic`) or in the request body
(`client_secret_post`).

```php
use Sritterkh\OAuth\ClientAuth\{ClientSecretBasic, ClientSecretPost};
use Sritterkh\OAuth\Credential\SecretReference;

$builder->clientAuthentication(new ClientSecretBasic(SecretReference::environment('OIDC_CLIENT_SECRET')));
```

```yaml
client: { id: website, authentication: { method: client_secret_basic, secret: env://OIDC_CLIENT_SECRET } }
```

Secrets are given as references (`env://`, `file://`, `plain:`), never written into the configuration itself; see
[secrets and keys](../guides/configuration.md#secrets-and-keys).

## Signed assertion with the client secret { #client-secret-jwt }

<!-- feature: client-secret-jwt -->

The client signs a short-lived JWT with its secret (HMAC) instead of sending the secret itself. The algorithm is the
strongest one the provider offers and the profiles allow; the secret needs at least 256 bits for HS256.

```yaml
client: { id: website, authentication: { method: client_secret_jwt, secret: env://OIDC_CLIENT_SECRET, algorithm: HS512 } }
```

## Signed assertion with a private key { #private-key-jwt }

<!-- feature: private-key-jwt -->

The client signs the assertion with its private key; the provider knows only the public key. No shared secret has
to be stored at the provider or transmitted. FAPI 2.0 requires this method or mutual TLS.

```php
use Sritterkh\OAuth\ClientAuth\PrivateKeyJwt;
use Sritterkh\OAuth\Credential\KeyReference;

$builder->clientAuthentication(new PrivateKeyJwt(KeyReference::file('/etc/oauth/website.pem')));
```

```yaml
client:
  id: website
  authentication: { method: private_key_jwt, key: file:///etc/oauth/website.pem, key_passphrase: env://KEY_PASS }
```

Keys can be PEM (key, certificate, bundle), JWK or JWK Set. `$rp->publicJwks()` returns the public keys to register
at the provider or to serve as `jwks_uri`; it never contains private key material. The TYPO3 extension and the
WordPress plugin show them in their admin interface.

## Client certificate { #tls-client-auth }

<!-- feature: tls-client-auth -->

The client authenticates with the TLS client certificate it presents: a certificate of a PKI (`tls_client_auth`) or
a self-signed one whose public key is registered at the provider (`self_signed_tls_client_auth`). It needs the `mtls`
extension, which also binds tokens to the certificate, see [certificate-bound tokens](sender-constrained-tokens.md#mtls-bound-tokens).

```yaml
client: { id: website, authentication: { method: tls_client_auth } }
extensions:
  mtls: { certificate: /etc/oauth/client.crt, key: /etc/oauth/client.key }   # integrations
```

With the library, pass an HTTP client that presents the certificate, see the
[reference](../reference/oauth-client.md#mutual-tls).

## Public clients { #public-client }

<!-- feature: public-client -->

Clients that can't keep a secret, such as command-line tools, authenticate with nothing but their client ID
(`method: none`); PKCE protects the code. Use a confidential method for server-side applications whenever the
provider allows it.

## Negotiation of the strongest method { #negotiation }

<!-- feature: negotiation -->

With `auto`, the client picks the strongest method the provider offers in `token_endpoint_auth_methods_supported`,
the profiles allow and the credentials support: `private_key_jwt` with a key, otherwise `client_secret_jwt`,
`client_secret_basic` or `client_secret_post` with a secret.

```php
use Sritterkh\OAuth\ClientAuth\AutomaticClientAuthentication;
use Sritterkh\OAuth\Credential\KeyReference;
use Sritterkh\OAuth\Credential\SecretReference;

$builder->clientAuthentication(new AutomaticClientAuthentication(
    secret: SecretReference::environment('OIDC_CLIENT_SECRET'),
    key: KeyReference::file('/etc/oauth/website.pem'),
));

$rp->oauth->context->negotiated()->describe();   // what was chosen
```

Provider metadata lists the methods a provider supports in general. A client that is registered for one method only
must name it, or the provider rejects the negotiated one.
