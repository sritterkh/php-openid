# Security

The libraries are secure without configuration and become stricter with it. Three mechanisms work together.

## Baseline, always on

The `baseline` profile follows the OAuth 2.0 Security Best Current Practice ([RFC 9700](https://www.rfc-editor.org/rfc/rfc9700))
and is active unless a client explicitly chooses `legacy`:

- PKCE with S256 for every authorization request; state and nonce with 256 bits of entropy.
- TLS for all endpoints and redirect URIs (loopback addresses excepted).
- Only asymmetric signature algorithms for tokens from the server; `alg: none` is never accepted.
- Issuer identification ([RFC 9207](https://www.rfc-editor.org/rfc/rfc9207)) whenever the server advertises it, and
  mix-up protection: a transaction remembers the issuer it was started with.
- Pushed authorization requests ([RFC 9126](https://www.rfc-editor.org/rfc/rfc9126)) whenever the server offers them.
- Complete ID token validation, also of refreshed ID tokens; replay protection for logout tokens and DPoP nonces.
- Tokens, codes, secrets and assertions are never logged.

## Security profiles

Profiles restrict what a client may be configured to do and what it accepts at runtime. They are checked when the
configuration is built, when the provider metadata is loaded, and when responses arrive.

| Profile | Purpose |
|---|---|
| `baseline` | RFC 9700, the default |
| `oauth21` | OAuth 2.1: PKCE must be advertised by the server |
| `fapi2-security` | FAPI 2.0 Security Profile: PAR, `private_key_jwt` or mutual TLS, sender-constrained tokens (DPoP or mTLS), PS256/ES256/EdDSA |
| `legacy` | Explicit opt-out for providers that cannot meet current best practice |

When profiles are combined, the strictest rule wins. Your own profiles (e.g. a corporate policy) extend the built-in
ones; see [security profiles](../library/oauth-client.md#security-profiles).

## Negotiation and assessment

After discovery, a client chooses the strongest options that configuration, profiles, credentials and provider all
support: client authentication method (`auto` picks `private_key_jwt`, `client_secret_jwt`, `client_secret_basic` or
`client_secret_post`), assertion algorithm, PKCE method, issuer identification and PAR.

The security assessment rates configuration, provider and negotiated result with a grade from A to F, a score and
findings with recommendations and specification references:

```php
$report = $rp->assessSecurity();
$report->grade();
$report->findingsFor('client.authentication');   // e.g. next to the form field
```

All integrations show the assessment: the TYPO3 backend module and the WordPress settings page per provider, the
commands `sritterkh:openid:assess` (Symfony) and `openid:assess` (Laravel), both with `--min-grade` for pipelines.

## Secrets and keys

Secrets and keys are references, never values in configuration files: `env://VARIABLE`, `file:///path`, and — for values
the application stores securely itself — `plain:value` (secrets) or `inline:{json}` (keys). The integrations encrypt
secrets entered in admin forms with keys derived from the secret of the application. See
[configuration](configuration.md).

## Reporting vulnerabilities

Please report security issues privately, as described in the
[security policy](https://github.com/sritterkh/php-openid/security/policy).
