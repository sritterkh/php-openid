# Tokens and APIs

Using the tokens of a login or a grant after they were issued.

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

## Calling APIs with access tokens { #bearer }

<!-- feature: bearer -->

The resource client adds the access token to requests: `Authorization: Bearer …`, or `DPoP …` with a proof for
DPoP-bound tokens. It repeats a request once when a resource server asks for a DPoP nonce.

```php
use Sritterkh\OAuth\Bearer\BearerError;

$response = $rp->oauth->resources()->send($requestFactory->createRequest('GET', 'https://api.example.com/orders'), $tokens);

// or only add the header and send the request yourself (bearer tokens)
$request = $rp->oauth->bearer()->authorize($apiRequest, $tokens);

// errors of the resource server (WWW-Authenticate)
$error = BearerError::fromResponse($response);
```

Tokens are sent in the header only, never in the body or the query string.

## Token revocation { #revocation }

<!-- feature: revocation -->

Invalidates tokens at the provider, for example the refresh token at logout.

```php
use Sritterkh\OAuth\Token\TokenTypeHint;

$rp->oauth->revocation()->revokeTokenSet($tokens);      // the refresh token if there is one, else the access token
$rp->oauth->revocation()->revoke($token, TokenTypeHint::AccessToken);
```

Revoking a refresh token also invalidates the access tokens issued with it (RFC 7009, section 2.1), which is why
`revokeTokenSet()` sends only the refresh token when there is one.

## Token introspection { #introspection }

<!-- feature: introspection -->

Asks the provider whether a token is still active and what it stands for, with a typed result.

```php
$introspection = $rp->oauth->introspection()->introspect($token);
$introspection->active;
```
