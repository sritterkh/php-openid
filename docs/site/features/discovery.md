# Discovery and registration

How the client learns about the provider, and how it can register itself.

## Provider metadata and keys { #discovery }

<!-- feature: discovery -->

The client reads the provider metadata from the issuer and checks that it names the same issuer, so a provider can't
speak for another one. Metadata and keys are cached (`metadata_cache_ttl`, default one hour); unknown signing keys
trigger a reload, which handles key rotation.

```yaml
issuer: https://id.example.com/realms/main
discovery: openid                 # openid (default for relying parties) | oauth | auto
metadata_cache_ttl: 3600
```

For servers without discovery, give the metadata instead of looking it up:

```yaml
metadata:
  issuer: https://as.example.com
  authorization_endpoint: https://as.example.com/authorize
  token_endpoint: https://as.example.com/token
  jwks_uri: https://as.example.com/jwks
```

The metadata is also checked against the security profiles: a provider that can't meet them is reported as
incompatible before the first login.

## Issuer discovery with WebFinger { #webfinger }

<!-- feature: webfinger -->

Finds the provider of a user from an e-mail address, an `acct:` URI or a URL, for applications that let users choose
their provider by typing their address.

```php
use Sritterkh\OpenIdConnect\Discovery\WebFinger;

$issuer = new WebFinger($environment)->discoverIssuer('alice@example.com');
```

Only trust issuers you know: discovery tells you who claims to be the provider, not whether you should accept it.

## Dynamic client registration { #dynamic-registration }

<!-- feature: dynamic-registration -->

Registers the client at the provider at runtime. The registration metadata is derived from the configuration:
redirect URIs, grant types, client authentication, public keys and post-logout redirect URIs. Further metadata such
as `client_name` or `backchannel_logout_uri` goes into the third argument.

```php
$metadata = RegistrationMetadata::fromConfiguration($configuration, $rp->publicJwks(), ['client_name' => 'Website']);
$registered = ClientRegistration::forIssuer('https://id.example.com', $environment)->register($metadata, $initialAccessToken);
// $registered->clientId, $registered->clientSecret
```

The client rejects registration responses that replace the redirect URIs it asked for.
