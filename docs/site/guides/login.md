# Login in your application

A login with OpenID Connect needs two routes in your application, and optionally a few more. This guide shows what
each route does with the library; the framework only routes requests and keeps the session.

| Route | Method | Purpose |
|---|---|---|
| Login | GET | starts the authorization and redirects to the provider |
| Callback (redirect URI) | GET, or POST with `response_mode=form_post` | validates the response and signs the user in |
| Logout | POST | ends the local session and, optionally, the session at the provider — see [tokens and logout](tokens-and-logout.md) |
| Return from logout | GET | the post-logout redirect URI |
| Initiate login | GET/POST | optional: third-party initiated login (`initiate_login_uri`) |
| Back-/front-channel logout | POST/GET | optional: the provider ends local sessions |

## The relying party

Create one `RelyingParty` per provider, usually as a service of your container:

```php
$rp = RelyingParty::create($configuration, $environment);
```

The [configuration](configuration.md) comes from a builder or an array; the `Environment` holds the PSR services (HTTP
client, factories, cache, clock, logger) — see [getting started](../getting-started.md#1-the-environment).
Discovery happens on first use and is cached.

## Login route

```php
use Sritterkh\OpenIdConnect\Request\AuthenticationRequest;

$redirect = $rp->authorize(new AuthenticationRequest());
$transactionStore->save($redirect->transaction);

return redirect($redirect->url);
```

`authorize()` adds `openid`, state, nonce and PKCE, and pushes the request to the provider when it supports PAR. The
transaction (state, PKCE verifier, nonce, issuer, redirect URI, expiry) must survive until the callback, **bound to the
browser**:

- `new ArrayTransactionStore($_SESSION)` works on a session array;
- implement `TransactionStore` on top of your framework session;
- or store `$redirect->transaction->toArray()` yourself and call `completeWithTransaction()` in the callback.

!!! warning "Response mode `form_post` and SameSite cookies"
    With `form_post`, the provider returns with a cross-site POST, which does not carry `SameSite=Lax` session
    cookies. Keep the transaction in a cookie of its own instead — `TransactionCookie` of the
    [integration kit](../reference/integration-kit.md) is an encrypted one, used by all integration examples.

Never keep transactions in a store shared by all users: that defeats the CSRF protection of `state`.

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

Keep where the user wanted to go (a path of your application, never an absolute URL from the request) with the
transaction, and redirect there after the callback.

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
with PKCE and client authentication, validates the ID token completely and fetches the UserInfo claims. The result:

```php
$result->idToken->issuer();      // together with the subject: the stable identity
$result->subject();
$result->claims();               // user claims of ID token and UserInfo, see "Claims and user data"
$result->tokens;                 // access token, refresh token, expiry
$result->sessionBinding();       // to find the local session again at logout
$result->transaction;            // the transaction, e.g. data you stored with it
```

Then sign the user in with your framework:

1. Find the local user by **issuer and subject** — not by e-mail address, which can change or be reassigned. Create or
   link users as your application requires; see [claims and user data](claims.md).
2. Regenerate the session ID (session fixation) and store the user, `sessionBinding()->toArray()` and — if you need
   them — the tokens. Store tokens as confidentially as passwords; DPoP-bound token sets contain their private key.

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
