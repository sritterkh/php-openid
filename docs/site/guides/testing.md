# Testing your integration

With `sritterkh/oauth-test-kit` you can test whole login flows of your application without a real provider and
without network access.

```bash
composer require --dev sritterkh/oauth-test-kit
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

## An OpenID Provider in your tests

`FakeOpenIdProvider` is a PSR-18 client that answers like a strict OpenID Provider: discovery, JWKS, PAR, token
endpoint (all grants), UserInfo, revocation, introspection and logout. It checks redirect URIs, PKCE, single-use codes
and client authentication. Use it as the HTTP client of the `Environment`:

```php
use Sritterkh\OAuthTestKit\Provider\FakeOpenIdProvider;
use Sritterkh\OAuthTestKit\TestEnvironment;
use Sritterkh\OpenIdConnect\RelyingParty;

$provider = new FakeOpenIdProvider('https://op.test')
    ->registerClient('website', 'a-client-secret-with-at-least-32-bytes!', ['https://rp.test/callback'])
    ->addUser('alice', ['email' => 'alice@example.org', 'email_verified' => true, 'groups' => ['staff']]);

$test = new TestEnvironment($provider, $provider->clock);
$rp = RelyingParty::create($configuration, $test->environment);

$redirect = $rp->authorize();
$callbackUrl = $provider->authorize($redirect->url, 'alice');   // plays browser and login page
// dispatch $callbackUrl to the callback route of your application and assert the signed-in user
```

In a framework test, register the provider as the HTTP client service, call your login route, pass the `Location` to
`$provider->authorize()` and request the returned callback URL. The integration examples work this way, e.g.
[the Symfony bundle's tests](https://github.com/sritterkh/php-openid/tree/main/packages/symfony-bundle/tests/Functional).

## Scenarios

| Scenario | How |
|---|---|
| The user cancels | `$provider->deny($authorizationUrl)` |
| Step-up | `$provider->achieveAcr('phr')` |
| Roles only in the access token | `$provider->issueJwtAccessTokens(['alice' => ['realm_access' => ['roles' => ['admin']]]])` |
| Claims only in UserInfo | `$provider->addUserInfoClaims('alice', ['department' => 'Sales'])` |
| PAR or signed request objects required | `requirePushedAuthorizationRequests()`, `requireSignedRequestObjects()` |
| DPoP nonces | `requireDpopNonce('n-1')` |
| RP-initiated logout | `allowPostLogoutRedirect()`, `endSession($logoutUrl)` |
| Back-channel logout | `$provider->logoutToken($clientId, $subject, $sessionId)` |
| Device flow | `approveDevice($userCode)`, `denyDevice($userCode)` |
| Expired tokens | advance `$provider->clock` |

## Other doubles

`MockHttpClient` (queued responses), `RoutingHttpClient` (by method and URL), `ArrayCache`, `FrozenClock` and
`TokenFactory` (signed and encrypted JWTs with generated keys); see the [reference](../reference/oauth-test-kit.md).
