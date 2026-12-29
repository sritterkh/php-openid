# Tokens, APIs and logout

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

// POST endpoint, registered as backchannel_logout_uri; no session, no CSRF token
try {
    $token = $rp->backChannelLogout()->handle($psr7ServerRequest);
    foreach ($sessions->all() as $session) {
        if ($token->matches(SessionBinding::fromArray($session->binding))) {
            $session->destroy();
        }
    }
    return new Response(200);
} catch (InvalidLogoutTokenException) {
    return new Response(400);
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
