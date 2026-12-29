# OpenID Connect conformance (relying party)

Runs the relying party test plans of the [OpenID Foundation conformance suite](https://gitlab.com/openid/conformance-suite)
against `sritterkh/openid-connect`, fully automated: no browser, no manual steps.

The suite plays the OpenID provider. It sends valid and deliberately broken responses (wrong issuer, forged signature,
replayed nonce, rotated keys, invalid logout tokens …) and decides from the requests of the relying party whether it
behaved correctly. In negative tests, the relying party passes by stopping, e.g. by never calling the UserInfo endpoint
with a rejected ID token.

The harness plays application and browser:

- `src/RelyingParties.php` configures the relying party the way an application would. Only issuer, client and URIs
  are set; everything else stays at the defaults.
- `src/Scenarios.php` performs what an application does in each test module (log in, refresh, log out, …).
- `src/Browser.php` follows the redirects of the provider and hands the navigation back to the relying party, including
  `form_post` responses and the front-channel logout page.
- `public/index.php` serves the back-channel logout endpoint and the request objects passed by reference
  (`https://rp/request-objects/…`, TLS via socat with a self-signed certificate) inside the Docker network.
- `src/Plans.php` lists the plans and every result that deviates from PASSED, with the reason. Any other deviation fails the run.

## Running

```bash
cd conformance
docker compose up -d --build              # suite (prebuilt images), MongoDB, nginx and the relying party
docker compose exec rp composer install
docker compose exec rp php bin/run.php    # all plans; or name plans, e.g. "basic config"
```

Single modules: `php bin/run.php --module=oidcc-client-test-signing-key-rotation config`. The suite UI is at
<https://localhost.emobix.co.uk:8443> (resolves to 127.0.0.1; self-signed certificate) and shows the full log of
every test. `docker compose down` removes everything; the database lives in a tmpfs.

## Plans and results

| Plan | Suite plan | Result |
|---|---|---|
| `basic` | Basic RP certification | all PASSED, `idtoken-sig-none` SKIPPED¹ |
| `form-post-basic` | Form Post Basic RP certification | all PASSED, `idtoken-sig-none` SKIPPED¹ |
| `config` | Config RP certification | all PASSED, `idtoken-sig-none` SKIPPED¹ |
| `dynamic-certification` | Dynamic RP certification (dynamic registration, WebFinger, request objects by reference) | all PASSED, `idtoken-sig-none` SKIPPED¹ |
| `dynamic` | Comprehensive RP test plan with dynamic registration, WebFinger, signed UserInfo, aggregated and distributed claims | all PASSED except `idtoken-sig-none` SKIPPED¹ and `userinfo-bearer-body`² |
| `fapi2` | FAPI 2.0 Security Profile (final) RP: `private_key_jwt`, PAR, DPoP, protected resource | all PASSED |
| `third-party-initiated-login` | Third-party initiated login | PASSED |
| `refresh-token` | Refresh token | all PASSED |
| `rp-initiated-logout` | RP-initiated logout | all PASSED |
| `back-channel-logout` | Back-channel logout | all PASSED |
| `front-channel-logout` | Front-channel logout | REVIEW³ |

1. Unsigned ID tokens are always rejected. The suite accepts this and marks the module as skipped.
2. Access tokens are sent only in the `Authorization` header (RFC 6750, section 2.1); the optional form body method is
   not offered.
3. The suite cannot observe what the relying party does in the logout iframe and always asks for a screenshot.

Not covered yet:

- **Session Management:** the tests need JavaScript in a real browser (`postMessage` to the check-session iframe).
  The suite's own CI does not automate them either.
- **Implicit and hybrid flows:** deliberately not supported (OAuth 2.0 Security BCP).

## Certification

An official certification is run on the hosted suite at <https://www.certification.openid.net> and submitted with the
certification package (logs plus a screenshot for modules in REVIEW). Against the hosted suite, the back-channel
logout endpoint must be reachable from the internet; the same harness works with `--suite=<url>` once the relying
party runs on a public host.
