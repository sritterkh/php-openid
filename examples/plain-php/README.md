# OAuth/OpenID Connect example: plain PHP

A framework-free application showing login, registration (`prompt=create`), callback, claims, token refresh, local
logout and the security assessment with `sritterkh/openid-connect`. About 120 lines in `public/index.php` and
`bootstrap.php`.

## Run with Keycloak

```bash
cd examples/plain-php
docker compose up --build
```

Open <http://localhost:8080> and sign in as `alice` / `alice`. The Keycloak admin console is at
<http://localhost:8081> (`admin` / `admin`).

The realm in `keycloak/realm-example.json` registers the client for `client_secret_jwt` with PKCE (S256). The client
negotiates this method automatically from the client secret, and Keycloak includes `iss` in authorization responses
(RFC 9207), which the client then requires. The page "Security assessment" shows what was negotiated and how the setup
is rated.

## Run against another provider

```bash
cd examples/plain-php
composer install
OIDC_ISSUER=https://id.example.com \
OIDC_CLIENT_ID=my-client \
OIDC_CLIENT_SECRET=my-secret \
OIDC_REDIRECT_URI=http://localhost:8080/callback \
php -S localhost:8080 -t public
```

Use `OIDC_CLIENT_KEY=/path/to/key.pem` instead of the secret for `private_key_jwt`. Plain HTTP is only accepted for
loopback addresses such as `localhost`.

## What the example deliberately leaves out

- It stores tokens in the PHP session; production applications should encrypt or not persist tokens they do not need.
- It only ends the local session. RP-initiated, front-channel and back-channel logout are described in the
  [`sritterkh/openid-connect` documentation](../../packages/openid-connect/README.md#logout).
