# Grants without login

The other OAuth 2.x grants, for clients that don't sign in users. They are in `sritterkh/oauth-client`; a relying
party contains a client as `$rp->oauth`. The integrations sign users in and don't offer these grants; use the
library next to them, see [APIs without a user](../guides/grants.md).

```php
use Sritterkh\OAuth\Client\ClientConfiguration;
use Sritterkh\OAuth\Client\OAuthClient;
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

## Client credentials { #client-credentials }

<!-- feature: client-credentials -->

Machine-to-machine access with the client's own credentials. `token()` reuses a cached token until shortly before it
expires.

```php
$tokens = $client->clientCredentials()->token(['reports:read']);
$response = $client->resources()->send($request, $tokens);
```

## Device authorization { #device-authorization }

<!-- feature: device-authorization -->

For devices without a browser or with limited input (TVs, command-line tools). The user confirms on another device.

```php
$authorization = $client->deviceAuthorization()->start(['profile']);
echo "Open {$authorization->verificationUri} and enter {$authorization->userCode}\n";
$tokens = $client->deviceAuthorization()->await($authorization);   // honours interval and slow_down
```

Web applications keep `$authorization->toArray()` and call `poll()` once per request instead of `await()`.

## Token exchange { #token-exchange }

<!-- feature: token-exchange -->

A backend exchanges the token of a user for a token for a downstream API, as impersonation or delegation.

```php
use Sritterkh\OAuth\Grant\TokenExchange\TokenExchangeRequest;

$result = $client->tokenExchange()->exchange(
    TokenExchangeRequest::forSubject($userAccessToken)->withAudience('orders')->withScopes('orders:read'),
);
```

`audience` and `resource` can be repeated; an actor token makes it a delegation.

## JWT bearer grant { #jwt-bearer }

<!-- feature: jwt-bearer -->

Exchanges a signed JWT assertion for tokens, for example for a service acting on behalf of a user it already knows.

```php
use Sritterkh\Jose\Algorithm\SignatureAlgorithm;
use Sritterkh\OAuth\Credential\KeyReference;

$assertion = $client->jwtBearer()->createAssertion(KeyReference::file('/etc/oauth/service.pem'), SignatureAlgorithm::ES256, 'service', 'alice');
$tokens = $client->jwtBearer()->request($assertion, ['api']);
```

The algorithm must be allowed by the profiles.

## Rich authorization requests { #rar }

<!-- feature: rar -->

Fine-grained permissions as structured `authorization_details` instead of scopes, for example a payment the user
confirms. They work with every grant, also in pushed requests.

```php
use Sritterkh\OAuth\AuthorizationDetails\AuthorizationDetails;
use Sritterkh\OpenIdConnect\Request\AuthenticationRequest;

$details = AuthorizationDetails::of(['type' => 'payment_initiation', 'instructedAmount' => ['currency' => 'EUR', 'amount' => '45.00']]);
$redirect = $rp->authorize(new AuthenticationRequest()->withAuthorizationDetails($details));

// later: what was actually granted
$result->tokens->authorizationDetails()?->ofType('payment_initiation');
```
