# Building a framework integration

Whether you write a module for a platform or wire OpenID Connect into a single project, you need the same pieces. The
[integration examples](../examples/index.md) for TYPO3, WordPress, Symfony and Laravel all have them. This page lists
them and points to the code.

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

## 1. The environment from framework services

Map the services of the framework to the PSR interfaces of the `Environment`:

| Service | Symfony bundle | Laravel package | WordPress plugin | TYPO3 extension |
|---|---|---|---|---|
| HTTP client (PSR-18) | `Psr18Client` around `http_client` | Guzzle | adapter for `wp_remote_request()` | Guzzle of the core |
| Cache (PSR-16) | `Psr16Cache` around `cache.app` | cache store | transients | caching framework |
| Logger (PSR-3) | `logger` | log channel | own adapter | logging API |

See e.g. [`EnvironmentFactory` of the Laravel package](https://github.com/sritterkh/php-openid/blob/main/packages/laravel-openid/src/Http/EnvironmentFactory.php).

## 2. Providers from configuration

Take the [array schema](configuration.md) for the protocol part and add the keys of your integration (title, who may
sign in, how users are mapped). Resolve framework-specific secret values to references (`plain:`, `inline:`) and build
one relying party per provider, with redirect URIs generated from your routes:
[`Provider` of the Symfony bundle](https://github.com/sritterkh/php-openid/blob/main/packages/symfony-bundle/src/Provider/Provider.php),
[`RelyingPartyFactory`](https://github.com/sritterkh/php-openid/blob/main/packages/symfony-bundle/src/Provider/RelyingPartyFactory.php).

## 3. Routes and the transaction

Login, callback, return from logout, and optionally third-party login and request objects by reference (see
[login in your application](login.md)). The examples keep transactions in an encrypted cookie bound to the browser
(`TransactionCookie` of the [integration kit](../reference/integration-kit.md)), which also works for `form_post`
responses, and store where the user wanted to go with the transaction. Targets are restricted to paths of the
application with `TargetPath::sanitize()`.

```php
use Sritterkh\IntegrationKit\Crypto\SecretBox;
use Sritterkh\IntegrationKit\Http\TargetPath;
use Sritterkh\IntegrationKit\Http\TransactionCookie;

$box = new SecretBox($applicationSecret, 'transactions', 'myapp-tx:', 'myapp');
$cookie = new TransactionCookie('myapp_tx', $box)->load($_COOKIE['myapp_tx'] ?? null, time());

// login route
$cookie->saveWithData($redirect->transaction, ['target' => TargetPath::sanitize($_GET['target'] ?? null)]);
header('Set-Cookie: ' . $cookie->header(secure: true));

// callback route: $rp->handleCallback($request, $cookie), then send $cookie->header() again (the transaction is used up)
```

## 4. Users

Find users by issuer and subject, decide who may sign in (`AccessRules`), create or link users and map fields and
groups with rules on [claim references](claims.md#rules-on-claims). Then sign the user in with the framework's
mechanism: a Symfony authenticator, Laravel's session guard, `wp_set_auth_cookie()`, the TYPO3 authentication service.

| | Where to look |
|---|---|
| Symfony | [`OpenIdAuthenticator`](https://github.com/sritterkh/php-openid/blob/main/packages/symfony-bundle/src/Security/OpenIdAuthenticator.php) |
| Laravel | [`OpenIdController`](https://github.com/sritterkh/php-openid/blob/main/packages/laravel-openid/src/Http/Controllers/OpenIdController.php), [`EloquentUserResolver`](https://github.com/sritterkh/php-openid/blob/main/packages/laravel-openid/src/Auth/EloquentUserResolver.php) |
| WordPress | [`UserProvisioner`](https://github.com/sritterkh/php-openid/blob/main/packages/wordpress-oidcauthentication/src/Login/UserProvisioner.php) |
| TYPO3 | [`UserProvisioner`](https://github.com/sritterkh/php-openid/blob/main/packages/typo3-oidcauthentication/Classes/Provisioning/UserProvisioner.php) |

## 5. Logout and sessions

Keep provider, ID token and session binding with the session for RP-initiated logout; back-channel logout needs a way
to find sessions by subject and session ID ([tokens and logout](tokens-and-logout.md)).

## 6. Administration and tests

Show the URLs to register and the [security assessment](security.md#assessment) to administrators, and test the
complete flow with the [test kit](testing.md).
