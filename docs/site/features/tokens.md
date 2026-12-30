# Tokens and APIs

Using the tokens of a login or a grant after they were issued.

## Calling APIs with access tokens { #bearer }

<!-- feature: bearer -->

The resource client adds the access token to requests: `Authorization: Bearer …`, or `DPoP …` with a proof for
DPoP-bound tokens. It repeats a request once when a resource server asks for a DPoP nonce.

```php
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
