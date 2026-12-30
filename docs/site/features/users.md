# Users in the application

What the integrations do with a successful login. The protocol ends with the validated claims; these features are
built on the [integration kit](../reference/integration-kit.md), so the rules behave the same in every integration.
The guide [claims and user data](../guides/claims.md#users-in-your-application) explains the reasoning behind them.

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

## Access conditions on claims { #access-conditions }

<!-- feature: access-conditions -->

Decide who may sign in, by claims. A condition `claim = value` is met when the claim has that value or is a list
containing it; `*` means the claim must be present and not empty. Conditions can be combined with `any` or `all`.

```yaml
access:
  match: any
  rules:
    - { claim: access_token:realm_access.roles, value: staff }
    - { claim: groups, value: staff }
```

```php
use Sritterkh\IntegrationKit\Access\AccessRules;
use Sritterkh\IntegrationKit\Claims\ClaimSet;

$rules = AccessRules::fromArray(['match' => 'any', 'rules' => [['claim' => 'groups', 'value' => 'staff']]], 'access');
$rules->allows(ClaimSet::fromResult($result));
```

Admin forms use the line format (`claim = value`, one rule per line) that `LineFormat` parses.

## Linking and creating accounts { #provisioning }

<!-- feature: provisioning -->

Accounts are linked to the provider by issuer and subject, which stay the same per provider, unlike e-mail
addresses. Depending on the configuration, the integrations create an account at the first login, only link existing
ones, or both; linking an existing account by e-mail address is possible for providers you trust, only with a
verified address, and only when exactly one account has it. Accounts created this way never get administrator
rights. Profile fields can be updated from claims at every login.

The Symfony bundle loads users from your user provider or your own `OpenIdUserLoader`, so linking is up to your
application there.

## Groups and roles from claims { #role-mapping }

<!-- feature: role-mapping -->

Map claims to groups or roles with explicit rules (`claim = value => target`), never by copying a claim into a
privilege. With synchronisation, mapped groups the user no longer qualifies for are removed at the next login.

```yaml
group_mapping:
  - { claim: groups, value: editors, group: 3 }
group_sync: sync        # add: only add mapped groups
```

The Laravel package leaves the mapping to a listener of its `OpenIdAuthenticated` event.

## Password logins next to single sign-on { #password-logins }

<!-- feature: password-logins -->

Once users sign in with the provider, password logins become a second way in that bypasses its policies (MFA, account
locks). The integrations can restrict them: for linked accounts, for some groups or roles, or for everybody. An
emergency switch outside the database (an environment variable or a constant) allows password logins again while the
provider is unavailable.
