# Features

This section lists every flow and extension of OAuth 2.x and OpenID Connect that the libraries implement. For each
one it gives:

- the sections of the specifications it follows;
- how to use it, with the library and in the array configuration that all integrations accept;
- the evidence: the modules of the [OpenID Foundation conformance suite](conformance.md) it passes, and the tests in
  this repository;
- the integrations that support it, each with a link to its configuration.

## Reading the badges

[sritterkh/openid-connect](../reference/openid-connect.md){ .badge .library } the library implements it.
[TYPO3](../examples/typo3.md){ .badge .typo3 } the integration supports it, built in or with a field in its admin
interface. [TYPO3](../examples/typo3.md#protocol-options){ .badge .typo3 .config } (dashed) it works through the
provider configuration of the integration, which is passed to the library as it is. Hover a badge for details.

Integrations without a badge do not support the feature. That usually means the integration only signs users in and
does not keep tokens for later use, so grants, refresh, revocation and introspection are left to your own code with
the library.

## Matrix

In the integration columns, ✓ means built in, *config* works through the provider configuration, and *partly* has
restrictions (hover for details). Each entry links to the configuration in that integration.

<!-- feature-matrix -->

## What is not implemented

- **Implicit and hybrid flows** (`response_type` containing `token` or `id_token`). OAuth 2.0 Security Best Current
  Practice ([RFC 9700, section 2.1.2](https://www.rfc-editor.org/rfc/rfc9700.html#section-2.1.2)) advises against
  them, and OAuth 2.1 drops them.
- **Resource owner password credentials** ([RFC 9700, section 2.4](https://www.rfc-editor.org/rfc/rfc9700.html#section-2.4)
  forbids it).
- **Unsigned ID tokens** (`alg: none`). They are always rejected.
- **Access tokens in the request body or query** ([RFC 6750, sections 2.2 and 2.3](https://www.rfc-editor.org/rfc/rfc6750.html#section-2.2)).
  Only the `Authorization` header is used.
- **Self-issued OpenID Providers** ([Core, section 7](https://openid.net/specs/openid-connect-core-1_0.html#SelfIssued)).
