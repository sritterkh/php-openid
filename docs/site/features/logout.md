# Logout

Ending the session in the application and the session at the provider together. The integrations register the
routes for all three logout specifications; the URLs to register at the provider are shown in their admin interface
or by their `assess` command.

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

## RP-initiated logout { #rp-initiated-logout }

<!-- feature: rp-initiated-logout -->

The application ends its own session and sends the user to the provider's `end_session_endpoint`, with the ID token
as hint and a `state` that is checked when the user comes back.

```php
use Sritterkh\OpenIdConnect\Logout\LogoutRequest;

// Logout route (POST, with CSRF protection): end the local session first
$redirect = $rp->logout()->start(new LogoutRequest(idTokenHint: $idToken, postLogoutRedirectUri: 'https://www.example.com/logged-out'));
$_SESSION['logout_state'] = $redirect->state;
return redirect($redirect->url);

// Post-logout redirect URI
$rp->logout()->verifyReturn($psr7ServerRequest, $_SESSION['logout_state']);
```

```yaml
openid_connect:
  post_logout_redirect_uris: [https://www.example.com/logged-out]   # the integrations set it themselves
```

`$rp->logout()->isSupported()` tells whether the provider offers it.

## Back-channel logout { #back-channel-logout }

<!-- feature: back-channel-logout -->

When the user logs out at the provider or in another application, the provider sends a signed logout token to the
client, server to server. The client validates it (signature, issuer, audience, events, no `nonce`, `jti` replay
protection) and ends the matching sessions.

```php
use Sritterkh\OpenIdConnect\Exception\InvalidLogoutTokenException;
use Sritterkh\OpenIdConnect\Session\SessionBinding;

// POST endpoint, registered as backchannel_logout_uri; no session, no CSRF token
try {
    $token = $rp->backChannelLogout()->handle($psr7ServerRequest);
    // end every local session whose binding matches: $token->matches(SessionBinding::fromArray($stored))
    return $responseFactory->createResponse(200);   // PSR-17
} catch (InvalidLogoutTokenException) {
    return $responseFactory->createResponse(400);
}
```

Store `$result->sessionBinding()->toArray()` with the session at login. Applications that can't look up their
sessions by provider session record the logout instead and check it on the next request:
`SessionRevocations` from the [integration kit](../reference/integration-kit.md) does that with a PSR-16 cache.
The Symfony bundle, the Contao bundle and the Laravel package use it; the TYPO3 extension and the WordPress plugin
keep their own session registry.

## Front-channel logout { #front-channel-logout }

<!-- feature: front-channel-logout -->

The provider loads the client's logout URL in an iframe with `iss` and `sid`. The client checks both and ends the
session.

```php
['sessionId' => $sid] = $rp->frontChannelLogout()->handle($psr7ServerRequest);
```

The page must be allowed in a frame of the provider: no `X-Frame-Options: DENY` and a `frame-ancestors` that allows
the provider. Browsers that block third-party cookies may not send the session cookie in the iframe; back-channel
logout doesn't depend on that and is the better choice where the provider supports it.

## Session management { #session-management }

<!-- feature: session-management -->

The application watches the session at the provider from the browser: a hidden RP iframe asks the provider's
`check_session_iframe` regularly whether the session changed and sends the user to a URL of your choice when it did.

```php
$html = $rp->sessionManagement()->rpFrame($result, changedUrl: '/auth/recheck', interval: 10, nonce: $cspNonce);
```

The integrations don't embed the iframe. The conformance suite doesn't automate these tests either, since they need
JavaScript in a real browser.
