# Login

How users sign in: the authorization code flow and the options of the authentication request. The guide
[login in your application](../guides/login.md) shows the routes around it.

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

## Authorization code flow with PKCE { #authorization-code }

<!-- feature: authorization-code -->

The only flow for signing in users. Every request carries `state`, `nonce` and a PKCE challenge (S256, verifier with
256 bits of entropy). The callback checks `state` and the issuer of the response, redeems the code with the PKCE
verifier and client authentication, and validates the ID token.

```php
// Login route
$redirect = $rp->authorize();
$transactionStore->save($redirect->transaction);   // bound to the browser, see "Transactions"
return redirect($redirect->url);

// Callback route
$result = $rp->handleCallback($psr7ServerRequest, $transactionStore);
$result->subject();
$result->claims()->email();
```

A transaction can be used once and expires after 600 seconds (`settings.transaction_lifetime`). PKCE can't be turned
off; under the `legacy` profile, `settings.pkce_methods: [plain]` allows the plain method for old servers.

## Response mode form_post { #form-post }

<!-- feature: form-post -->

With `form_post`, the provider returns the authorization response in an auto-submitted POST form instead of the query
string, so code and state don't end up in the browser history or in logs. `handleCallback()` reads both.

```php
use Sritterkh\OpenIdConnect\Request\AuthenticationRequest;

$rp->authorize(new AuthenticationRequest()->withParameter('response_mode', 'form_post'));
```

The POST is a cross-site request, which doesn't carry session cookies with `SameSite=Lax`. Keep the transaction in a
cookie of its own with `SameSite=None`, for example the encrypted `TransactionCookie` of the
[integration kit](../reference/integration-kit.md). The Symfony bundle, the Contao bundle and the Laravel package
accept these callbacks. They don't ask for `form_post` themselves, though, so they only receive it from providers
that use it by default.

## Sign-up at the provider (prompt=create) { #registration }

<!-- feature: registration -->

Sends the user to the registration page of the provider instead of the login page. The request fails early if the
provider doesn't list `create` in `prompt_values_supported`.

```php
use Sritterkh\OpenIdConnect\Request\AuthenticationRequest;

$rp->authorize(new AuthenticationRequest()->forRegistration());
```

The integrations start it with the parameter `register=1` on their login route.

## Authentication age and strength { #authentication-requirements }

<!-- feature: authentication-requirements -->

`max_age` limits how long ago the user authenticated, and a required `acr` demands an authentication strength, for
example a phishing-resistant method (EAP ACR values `phr` and `phrh`). Both are checked in the ID token. A login that
doesn't meet them fails with `AuthenticationRequirementException` (error code
`security.authentication_requirement_not_met`), so the application can ask the user to sign in again.

```php
use Sritterkh\OpenIdConnect\Request\{AuthenticationRequest, EapAcr, Prompt};

$rp->authorize(new AuthenticationRequest()
    ->withMaxAge(300)                                  // auth_time required and checked
    ->withRequiredAcr(EapAcr::PHISHING_RESISTANT)      // "phrh" satisfies "phr"
    ->withPrompt(Prompt::Login));
```

For every login of a client:

```yaml
openid_connect:
  default_max_age: 3600
  require_auth_time: true
```

`withAcrValues()` only asks for an `acr`; `withRequiredAcr()` also enforces it. The TYPO3 extension uses both for
[step-up before sensitive actions](../examples/typo3.md#step-up-for-sensitive-actions) and requires an `acr` for the
backend.

## Step-up on request of a resource server { #step-up }

<!-- feature: step-up -->

A resource server can answer a request with `insufficient_user_authentication` and say which `acr_values` or
`max_age` it needs. The client turns that challenge into a new authentication request:

```php
use Sritterkh\OAuth\Bearer\BearerError;
use Sritterkh\OpenIdConnect\Request\AuthenticationRequest;

$challenge = BearerError::fromResponse($apiResponse);
if ($challenge?->isInsufficientUserAuthentication()) {
    $redirect = $rp->authorize(AuthenticationRequest::forStepUp($challenge));
}
```

## Individual claims with the claims parameter { #claims-parameter }

<!-- feature: claims-parameter -->

Requests single claims for the ID token or the UserInfo response, optionally as essential or with expected values.

```php
use Sritterkh\OpenIdConnect\Claims\ClaimsRequest;
use Sritterkh\OpenIdConnect\Request\AuthenticationRequest;

$rp->authorize(new AuthenticationRequest()->withClaims(ClaimsRequest::create()
    ->withIdTokenClaim('email', essential: true)
    ->withUserInfoClaim('address')
    ->withRequiredAcr('phr')));     // "acr" as essential claim; the value is enforced like withRequiredAcr()
```

## Login initiated by the provider { #third-party-login }

<!-- feature: third-party-login -->

A portal or the provider starts the login by calling the client's `initiate_login_uri` with `iss` and optionally
`login_hint` and `target_link_uri`. The client checks that `iss` is its provider and that the target belongs to the
application (open redirect protection), then starts a normal login.

```php
// Route registered as initiate_login_uri (GET and POST)
$login = $rp->initiateLogin($psr7ServerRequest);
$redirect = $rp->authorize($login->authenticationRequest());
```

The integrations have this route built in; the URL to register is shown in their admin interface or by their
`assess` command.

## Refresh tokens { #refresh }

<!-- feature: refresh -->

Refreshes the tokens of a login. A new ID token in the response must belong to the same authentication: same issuer,
subject, audience, `azp` and `auth_time` (Core, section 12.2).

```php
if ($result->tokens->isExpired($clock->now(), leeway: 30)) {
    $result = $rp->refresh($result);
}
```

Request `offline_access` only if you use refresh tokens while the user is away. With it, the client adds
`prompt=consent` as Core, section 11 requires; `openid_connect.offline_access_requires_consent: false` turns that off
for providers that don't need it.

The integrations sign users in and keep only the ID token for logout. For API calls on behalf of the user, keep the
`TokenSet` of the login yourself (for example in a listener of the login event) and refresh it with the library.

## Authorization without OpenID Connect { #plain-oauth }

<!-- feature: plain-oauth -->

For OAuth 2.x authorization servers that aren't OpenID Providers, `OAuthClient` runs the same flow with PKCE, PAR,
JAR and DPoP, but without ID token and claims.

```php
use Sritterkh\OAuth\Client\OAuthClient;

$client = OAuthClient::create($clientConfiguration, $environment);
$redirect = $client->authorizationCode()->start();
$result = $client->authorizationCode()->complete($psr7ServerRequest, $transactionStore);
$result->tokens;
```

`discovery: oauth` reads the metadata from `/.well-known/oauth-authorization-server` (RFC 8414), `auto` tries both
locations.
