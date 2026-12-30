# Tokens, APIs and logout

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

## Calling APIs

```php
// Adds "Authorization: Bearer …" — or "DPoP …" with a proof for DPoP-bound tokens — and handles DPoP nonces
$response = $rp->oauth->resources()->send($requestFactory->createRequest('GET', 'https://api.example.com/orders'), $tokens);

// Or only authorize a request and send it yourself (bearer tokens)
$request = $rp->oauth->bearer()->authorize($apiRequest, $tokens);
```

When a resource server asks for a stronger authentication (RFC 9470), start a step-up login:

```php
use Sritterkh\OAuth\Bearer\BearerError;
use Sritterkh\OpenIdConnect\Request\AuthenticationRequest;

$challenge = BearerError::fromResponse($apiResponse);
if ($challenge?->isInsufficientUserAuthentication()) {
    $redirect = $rp->authorize(AuthenticationRequest::forStepUp($challenge));
}
```

## Refreshing and revoking

```php
if ($result->tokens->isExpired($clock->now(), leeway: 30)) {
    $result = $rp->refresh($result);        // a new ID token must belong to the same authentication
}

$rp->oauth->revocation()->revokeTokenSet($result->tokens);   // at logout, if you kept a refresh token
$rp->oauth->introspection()->introspect($token)->active;     // ask the server whether a token is still valid
```

Only request `offline_access` if you actually use refresh tokens while the user is away.

## Logout

There are three ways to end the session in your application and the one at the provider together.

### RP-initiated logout

Your application ends its session and sends the user to the provider (OpenID Connect RP-Initiated Logout):

```php
use Sritterkh\OpenIdConnect\Logout\LogoutRequest;

// Logout route (POST, with CSRF protection): end the local session first
$redirect = $rp->logout()->start(new LogoutRequest(idTokenHint: $idToken, postLogoutRedirectUri: 'https://www.example.com/logged-out'));
$_SESSION['logout_state'] = $redirect->state;
return redirect($redirect->url);

// Post-logout redirect URI
$rp->logout()->verifyReturn($psr7ServerRequest, $_SESSION['logout_state']);
```

`$rp->logout()->isSupported()` tells whether the provider offers it. Register the post-logout redirect URI at the
provider and in `openid_connect.post_logout_redirect_uris`.

### Back-channel logout

The provider calls your application server to server when the user logs out elsewhere:

```php
use Sritterkh\OpenIdConnect\Exception\InvalidLogoutTokenException;
use Sritterkh\OpenIdConnect\Session\SessionBinding;

// POST endpoint, registered as backchannel_logout_uri; no session, no CSRF token
try {
    $token = $rp->backChannelLogout()->handle($psr7ServerRequest);
    foreach ($sessions->all() as $session) {
        if ($token->matches(SessionBinding::fromArray($session->binding))) {
            $session->destroy();
        }
    }
    return $responseFactory->createResponse(200);   // PSR-17
} catch (InvalidLogoutTokenException) {
    return $responseFactory->createResponse(400);
}
```

The logout token is validated (signature, issuer, audience, events, `jti` replay protection). Store
`$result->sessionBinding()->toArray()` at login so you can find sessions by subject and session ID.

### Front-channel logout

The provider renders your endpoint in an iframe:

```php
['sessionId' => $sid] = $rp->frontChannelLogout()->handle($psr7ServerRequest);
```

## Session management

`$rp->sessionManagement()` supports OpenID Connect Session Management (the `check_session_iframe`), for applications
that watch the provider session in the browser.
