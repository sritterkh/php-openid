# Examples

Runnable installations with a preconfigured Keycloak, for trying out the libraries and integrations by hand. They use
the packages of the monorepository directly (Composer path repositories), so they are also the quickest way to test a
change. Each starts with `docker compose up -d --build` in its directory; the ports differ, so all can run at once.

| Example | Application | Keycloak | Users |
|---|---|---|---|
| [Plain PHP](#plain-php) | http://localhost:8080 | http://localhost:8081 | alice / alice |
| [TYPO3](#typo3) | http://localhost:8080 | http://localhost:8081 | alice, bob |
| [WordPress](#wordpress) | http://localhost:8090 | http://localhost:8091 | alice, bob, carol |
| [Symfony](#symfony) | http://localhost:8092 | http://localhost:8093 | alice, bob, carol |

The Keycloak administration accepts `admin` / `admin`. Plain PHP and TYPO3 use the same ports; run one of them at a time.

{examples}
