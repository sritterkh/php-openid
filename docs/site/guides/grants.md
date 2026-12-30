# APIs without a user, devices and more

Not every client signs in users. The other OAuth 2.x grants are in `sritterkh/oauth-client`. You create an
`OAuthClient` much like a relying party, from a `ClientConfiguration`:

```php
use Sritterkh\OAuth\Client\{ClientConfiguration, OAuthClient};
use Sritterkh\OAuth\ClientAuth\PrivateKeyJwt;
use Sritterkh\OAuth\Credential\KeyReference;

$client = OAuthClient::create(
    ClientConfiguration::builder('reports')
        ->issuer('https://id.example.com/realms/main')
        ->clientId('reports')
        ->clientAuthentication(new PrivateKeyJwt(KeyReference::file('/etc/oauth/reports.pem')))
        ->build(),
    $environment,
);
```

A relying party contains one as `$rp->oauth`.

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

## Machine to machine: client credentials

```php
// token() reuses a cached token until shortly before it expires
$tokens = $client->clientCredentials()->token(['reports:read']);
$response = $client->resources()->send($request, $tokens);
```

## Devices and command-line tools: device authorization

```php
$authorization = $client->deviceAuthorization()->start(['profile']);
echo "Open {$authorization->verificationUri} and enter {$authorization->userCode}\n";
$tokens = $client->deviceAuthorization()->await($authorization);

// Web applications: keep $authorization->toArray() and call poll() per request instead of await()
```

## Backends calling backends: token exchange

```php
use Sritterkh\OAuth\Grant\TokenExchange\TokenExchangeRequest;

$result = $client->tokenExchange()->exchange(
    TokenExchangeRequest::forSubject($userAccessToken)->withAudience('orders')->withScopes('orders:read'),
);
```

## Assertions: JWT bearer grant

```php
use Sritterkh\Jose\Algorithm\SignatureAlgorithm;
use Sritterkh\OAuth\Credential\KeyReference;

$assertion = $client->jwtBearer()->createAssertion(KeyReference::file('/etc/oauth/service.pem'), SignatureAlgorithm::ES256, 'service', 'alice');
$tokens = $client->jwtBearer()->request($assertion, ['api']);
```

## Fine-grained authorization: rich authorization requests

```php
use Sritterkh\OAuth\AuthorizationDetails\AuthorizationDetails;
use Sritterkh\OAuth\Grant\AuthorizationCode\AuthorizationRequest;

$details = AuthorizationDetails::of(['type' => 'payment_initiation', 'instructedAmount' => ['currency' => 'EUR', 'amount' => '45.00']]);
$redirect = $client->authorizationCode()->start(new AuthorizationRequest()->withAuthorizationDetails($details));
// later: what was actually granted
$tokens->authorizationDetails()?->ofType('payment_initiation');
```

## Plain OAuth 2.x login

Without OpenID Connect, the authorization code flow works the same way through `$client->authorizationCode()`
(`start()`, `complete()`), with PKCE, PAR, JAR and DPoP. You just don't get an ID token or claims.

## Dynamic client registration

```php
use Sritterkh\OAuth\Registration\ClientRegistration;
use Sritterkh\OpenIdConnect\Registration\RegistrationMetadata;

$metadata = RegistrationMetadata::fromConfiguration($configuration, $rp->publicJwks(), ['client_name' => 'Website']);
$registered = ClientRegistration::forIssuer('https://id.example.com', $environment)->register($metadata, $initialAccessToken);
// $registered->clientId, $registered->clientSecret
```

All grants are described in detail in the [reference of `sritterkh/oauth-client`](../reference/oauth-client.md#further-grants).
