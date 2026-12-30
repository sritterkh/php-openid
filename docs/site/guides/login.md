# Login in your application

A login with OpenID Connect needs two routes in your application, plus a few optional ones. Below is what each route
does with the library. The framework only has to route the requests and keep the session.

| Route | Method | Purpose |
|---|---|---|
| Login | GET | starts the authorization and redirects to the provider |
| Callback (redirect URI) | GET, or POST with `response_mode=form_post` | validates the response and signs the user in |
| Logout | POST | ends the local session and, optionally, the session at the provider (see [tokens and logout](tokens-and-logout.md)) |
| Return from logout | GET | the post-logout redirect URI |
| Initiate login | GET/POST | optional: third-party initiated login (`initiate_login_uri`) |
| Back-/front-channel logout | POST/GET | optional: the provider ends local sessions |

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

## The relying party

Create one `RelyingParty` per provider, usually as a service of your container:

```php
use Sritterkh\OpenIdConnect\RelyingParty;

$rp = RelyingParty::create($configuration, $environment);
```

The [configuration](configuration.md) comes from a builder or an array. The `Environment` holds the PSR services (HTTP
client, factories, cache, clock, logger), see [installation](../installation.md#the-environment).
Discovery runs on first use, and the result is cached.

## Login route

```php
use Sritterkh\OpenIdConnect\Request\AuthenticationRequest;

$redirect = $rp->authorize(new AuthenticationRequest());
$transactionStore->save($redirect->transaction);

return redirect($redirect->url);
```

`authorize()` adds `openid`, state, nonce and PKCE, and pushes the request to the provider when it supports PAR. The
transaction (state, PKCE verifier, nonce, issuer, redirect URI, expiry) has to be kept until the callback, tied to the
browser:

- `new ArrayTransactionStore($_SESSION)` works on a session array;
- implement `TransactionStore` on top of your framework session;
- or store `$redirect->transaction->toArray()` yourself and call `completeWithTransaction()` in the callback.

!!! warning "Response mode `form_post` and SameSite cookies"
    With `form_post`, the provider returns with a cross-site POST, which does not carry `SameSite=Lax` session
    cookies. Keep the transaction in a separate cookie instead. `TransactionCookie` from the
    [integration kit](../reference/integration-kit.md) is an encrypted one; all integration examples use it.

Don't keep transactions in a store shared by all users. It defeats the CSRF protection of `state`.

### Options of the authentication request

```php
use Sritterkh\OpenIdConnect\Request\{AuthenticationRequest, EapAcr, Prompt};

new AuthenticationRequest()
    ->withScopes('offline_access')                     // in addition to the configured scopes
    ->withPrompt(Prompt::Login)                        // force a new authentication
    ->withMaxAge(300)                                  // authentication at most 5 minutes old; auth_time is checked
    ->withRequiredAcr(EapAcr::PHISHING_RESISTANT)      // step-up: the login fails unless achieved
    ->withLoginHint('alice@example.org')
    ->withUiLocales('de-DE');

new AuthenticationRequest()->forRegistration();       // prompt=create: sign-up at the provider
```

If the user was on the way to a specific page, store that target with the transaction and redirect there after the
callback. Use a path within your application, never an absolute URL taken from the request.

## Callback route

```php
use Sritterkh\OAuth\Exception\OAuthException;

try {
    $result = $rp->handleCallback($psr7ServerRequest, $transactionStore);
} catch (OAuthException $exception) {
    $logger->warning($exception->getMessage(), $exception->context());

    return showLoginError($exception->publicMessage());   // or translate $exception->errorCode()
}
```

`handleCallback()` takes the transaction (single use), checks state and the issuer of the response, redeems the code
with PKCE and client authentication, validates the ID token and fetches the UserInfo claims. The result:

```php
$result->idToken->issuer();      // together with the subject: the stable identity
$result->subject();
$result->claims();               // user claims of ID token and UserInfo, see "Claims and user data"
$result->tokens;                 // access token, refresh token, expiry
$result->sessionBinding();       // to find the local session again at logout
$result->transaction;            // the transaction, e.g. data you stored with it
```

Then sign the user in with your framework:

1. Find the local user by issuer and subject. E-mail addresses can change or be reassigned, so they are no good as a
   key. Create or link users as your application requires; see [claims and user data](claims.md).
2. Regenerate the session ID (session fixation) and store the user, `sessionBinding()->toArray()` and, if you need
   them, the tokens. Treat tokens like passwords; DPoP-bound token sets also contain their private key.

### Errors

Every exception implements `OAuthException` with a stable `errorCode()`:

| Error code | Typical cause | What to show |
|---|---|---|
| `protocol.access_denied` | the user cancelled at the provider | "The sign-in was cancelled." |
| `transaction.not_found`, `transaction.expired` | callback without transaction: other browser, back button, timeout | "Please try again." |
| `security.authentication_requirement_not_met` | required `acr` or `max_age` not met | ask to sign in again |
| `security.*`, `protocol.*` | invalid responses, provider errors | a generic message; details are in the log |
| `transport.*`, `provider.*` | provider not reachable or incompatible | "The login provider is not available." |

`isUserFacing()` tells whether the user can act on an error. Exception messages and `context()` never contain tokens,
codes or secrets.

## Third-party initiated login

```php
// Route registered as initiate_login_uri
$login = $rp->initiateLogin($psr7ServerRequest);       // validates iss and target_link_uri
$redirect = $rp->authorize($login->authenticationRequest());
```

## Several providers

Configure one relying party per provider and put the provider's identifier into the routes, e.g.
`/auth/{provider}/callback`. Each transaction remembers its issuer, so responses cannot be mixed up between providers.
