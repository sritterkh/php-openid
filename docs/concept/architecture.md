# OAuth 2.x und OpenID Connect für PHP – Architekturkonzept

## 1. Ziel und Abgrenzung

Dieses Projekt ist eine Sammlung von PHP-Bibliotheken, mit der sich OAuth 2.x und OpenID Connect **vollständig und nach aktuellen
Best Practices** in beliebige PHP-Anwendungen integrieren lassen. Die Bibliotheken implementieren und testen die Protokolle;
HTTP-Terminierung, Routing, Sessions, Benutzerverwaltung und UI bleiben Aufgabe des einbettenden Frameworks.

**Leitprinzipien**

1. **Secure by default** – ohne explizite Angabe gilt ein Baseline-Profil auf Basis von RFC 9700 (OAuth 2.0 Security BCP).
   Unsichere Optionen müssen bewusst über ein Legacy-Profil freigeschaltet werden.
2. **Framework-agnostisch** – ausschließlich PSR-Schnittstellen nach außen, kein globaler Zustand, keine Superglobals,
   keine `session_start()`, kein `header()`.
3. **Mehrfach instanziierbar** – jede Client-Instanz ist ein unabhängiger, unveränderlicher Objektgraph. Beliebig viele
   Konfigurationen (z. B. TYPO3-Frontend gegen IdP A, TYPO3-Backend gegen IdP B) laufen parallel im selben Prozess.
4. **Opt-in-Erweiterungen** – jede Protokollerweiterung ist ein eigenes Modul, das explizit (oder implizit über ein
   Profil) aktiviert wird.
5. **Profile begrenzen Konfiguration** – Security-Profile (OAuth 2.1, FAPI 2.0, …) sind deklarative Regelwerke, die
   Konfiguration zur Build-Zeit und Server-Antworten zur Laufzeit prüfen. Nutzer können eigene Profile definieren.
6. **Spezifikations-Rückverfolgbarkeit** – jede Validierungsregel ist mit Spezifikation und Abschnitt annotiert und
   getestet; daraus wird eine Compliance-Matrix generiert.

**Fokus:** Das Projekt ist ein **Client**, der **echte Benutzer authentifiziert** und mit den dabei erhaltenen Tokens arbeitet.

**Nicht im Umfang (vorerst):**
- Authorization-Server-Funktionalität
- Resource-Server-Komponenten (Validierung eingehender Access Tokens, DPoP-Proof-Verifikation, Ausstellen von
  Step-up-Challenges). Der Client behandelt Access Tokens als opak; nur wenn die Konfiguration es verlangt, liest er
  die Claims von Access Tokens im JWT-Format (RFC 9068) für das Mapping, ohne sie als Resource Server zu prüfen.
- JARM (JWT Secured Authorization Response Mode) und damit FAPI 2.0 Message Signing
- RFC 8707 (Resource Indicators), RFC 7592 (Dynamic Client Registration Management)
- Self-Issued OP / SIOPv2, OpenID for Verifiable Credentials
- Benutzer-Provisioning-Logik (gehört in die Integrationen)

Alle Punkte lassen sich später über den Erweiterungsmechanismus (Abschnitt 5.2) ergänzen, ohne die Kern-API zu brechen.

## 2. Unterstützte Spezifikationen

### OAuth-Schicht (`sritterkh/oauth-client`)

| Spezifikation | Inhalt | Modul |
|---|---|---|
| RFC 6749 | OAuth 2.0 Framework: Authorization Code, Refresh, Client Credentials | Kern |
| RFC 6750 | Bearer Token Usage | Kern |
| RFC 7636 | PKCE (nur `S256`; `plain` nur im Legacy-Profil) | Kern (immer aktiv außer Legacy) |
| RFC 8414 | Authorization Server Metadata | Kern |
| RFC 9207 | `iss`-Parameter in der Authorization Response | Kern |
| RFC 7009 | Token Revocation | `Revocation` |
| RFC 7662 | Token Introspection | `Introspection` |
| RFC 7521 / 7523 | Assertion Framework, `private_key_jwt`, `client_secret_jwt`, JWT Bearer Grant | `ClientAuth`, `Grant\JwtBearer` |
| RFC 7591 | Dynamic Client Registration | `Registration` |
| RFC 8628 | Device Authorization Grant | `Grant\DeviceCode` |
| RFC 8693 | Token Exchange | `Grant\TokenExchange` |
| RFC 8705 | Mutual TLS: Client-Auth und zertifikatsgebundene Tokens | `Mtls` |
| RFC 9101 | JWT-Secured Authorization Request (JAR) | `Jar` |
| RFC 9126 | Pushed Authorization Requests (PAR) | `Par` |
| RFC 9396 | Rich Authorization Requests (`authorization_details`) | `Rar` |
| RFC 9449 | DPoP | `Dpop` |
| RFC 9470 | Step-up Authentication Challenge | `StepUp` |
| RFC 9700 | Security BCP | Grundlage des Baseline-Profils |

RFC 9068 (JWT Profile for Access Tokens) richtet sich an Resource Server. Für den Client sind Access Tokens bewusst opak;
die Spezifikation ist deshalb nicht Teil der Client-Bibliothek. Von RFC 9470 (Step-up) wird die Client-Seite umgesetzt:
Eine `insufficient_user_authentication`-Challenge einer aufgerufenen API wird erkannt und in einen neuen
Authorization Request mit den geforderten `acr_values`/`max_age` übersetzt.

### OpenID-Connect-Schicht (`sritterkh/openid-connect`)

| Spezifikation | Inhalt |
|---|---|
| OpenID Connect Core 1.0 | Code Flow, ID Token, UserInfo, Claims-Parameter, Request Objects, aggregierte/verteilte Claims, Third-Party-Initiated Login, verschlüsselte ID Tokens/UserInfo |
| OpenID Connect Discovery 1.0 | Provider Metadata, WebFinger-Issuer-Discovery (optional) |
| OpenID Connect Dynamic Registration 1.0 | Erweitert RFC 7591 um OIDC-Metadaten |
| RP-Initiated Logout 1.0 | Aufbau des End-Session-Requests, Validierung des Post-Logout-Redirects |
| Session Management 1.0 | `check_session_iframe`-Helfer, `session_state`-Validierung (Hinweis: durch Third-Party-Cookie-Restriktionen in Browsern nur eingeschränkt nutzbar) |
| Front-Channel Logout 1.0 | Validierung von `iss`/`sid` |
| Back-Channel Logout 1.0 | Validierung des Logout Tokens inkl. Replay-Schutz, spezifikationskonforme HTTP-Antwort |
| Initiating User Registration (`prompt=create`) | Prüfung von `prompt_values_supported`, Request-Builder |
| EAP ACR Values 1.0 | Konstanten `phr`, `phrh` sowie AMR-Werte, Prüfung im ID Token |

Hybrid- und Implicit-Flow werden **nicht** implementiert (in OAuth 2.1 und FAPI 2.0 unzulässig, durch Code Flow + PKCE
vollständig ersetzt). Sie können bei Bedarf später als Legacy-Modul ergänzt werden.

## 3. Paketstruktur (Monorepo)

Ein Monorepo `sritterkh/php-openid` unter `packages/*`, das per Subtree-Split (`git subtree split` in `split.yml`,
Push mit einem Deploy-Key pro Ziel-Repository) in die Read-only-Repositories `sritterkh/php-openid-<paket>` und als
einzelne Packagist-Pakete veröffentlicht wird.
Alle Pakete werden gemeinsam versioniert (Modell Symfony).

```
php-openid/
├── packages/
│   ├── jose/                          sritterkh/jose                          JOSE-Interfaces und Value Objects, keine Abhängigkeiten
│   ├── jose-web-token/                sritterkh/jose-web-token                Adapter auf web-token/jwt-library
│   ├── oauth-client/                  sritterkh/oauth-client                  OAuth 2.x Client
│   ├── openid-connect/                sritterkh/openid-connect                OIDC Relying Party
│   ├── oauth-test-kit/                sritterkh/oauth-test-kit                Fake OpenID Provider und Test-Doubles für Integrations-Tests
│   ├── integration-kit/               sritterkh/integration-kit               Gemeinsame Bausteine der Integrationen
│   ├── typo3-oidcauthentication/      sritterkh/typo3-oidcauthentication      TYPO3-Extension (Extension Key: oidcauthentication)
│   └── wordpress-oidcauthentication/  sritterkh/wordpress-oidcauthentication  WordPress-Plugin (in Entwicklung)
├── examples/
│   ├── plain-php/                     Minimalbeispiel ohne Framework mit Keycloak
│   └── typo3/                         Lokale TYPO3-Installation mit Keycloak für manuelle Tests
├── conformance/                       OpenID Foundation Conformance Suite (Docker) mit Test-Harness
└── docs/
```

```mermaid
graph TD
    jose[sritterkh/jose]
    jwt[sritterkh/jose-web-token] --> jose
    oauth[sritterkh/oauth-client] --> jose
    oidc[sritterkh/openid-connect] --> oauth
    kit[sritterkh/oauth-test-kit] -. dev .-> oidc
    ikit[sritterkh/integration-kit] --> oauth
    t3[typo3-oidcauthentication] --> oidc
    t3 --> ikit
    t3 --> jwt
    wp[wordpress-oidcauthentication] --> oidc
    wp --> ikit
    wp --> jwt
```

**Warum Erweiterungen nicht als eigene Pakete?** Die Module teilen interne Verträge (Pipeline-Stufen, Policy, Exceptions).
Ein Paket pro RFC würde eine Versionsmatrix erzeugen, ohne nennenswert Code-Größe zu sparen (PHP lädt per Autoloader nur,
was benutzt wird). Optional sind die Module durch **Aktivierung**, nicht durch Installation. Externe Abhängigkeiten, die
nur einzelne Module brauchen, werden über `suggest` deklariert.

**Abhängigkeiten der Kernpakete:** nur `psr/*`-Interfaces (`http-client`, `http-factory`, `http-message`,
`simple-cache`, `log`, `clock`, `event-dispatcher`). Optional `php-http/discovery` für das automatische Auffinden von
PSR-18/17-Implementierungen.

## 4. Laufzeitmodell: Konfiguration vs. Umgebung

Die zentrale Trennung, die Mehrfach-Instanziierung und Framework-Neutralität ermöglicht:

| | **Konfiguration** (`ClientConfiguration`) | **Umgebung** (`Environment`) |
|---|---|---|
| Inhalt | *Was* gesprochen wird: Issuer, Client-ID, Auth-Methode, Redirect-URIs, aktivierte Module, Profile | *Womit*: PSR-18-Client, PSR-17-Factories, Cache, Clock, Logger, Event-Dispatcher, Key-Provider |
| Quelle | PHP-Builder, Array (YAML, TYPO3-Site-Config, WP-Options) | DI-Container des Frameworks |
| Eigenschaft | Unveränderlich, serialisierbar, enthält **keine Geheimnisse**, nur Referenzen | Dienste, werden von mehreren Clients geteilt |

```php
$environment = new Environment(
    httpClient:     $psr18Client,
    requestFactory: $psr17Factory,
    streamFactory:  $psr17Factory,
    cache:          $psr16Cache,          // Metadata, JWKS, Replay-Schutz (jti)
    clock:          $psr20Clock,          // deterministisch testbar
    keys:           $keyProvider,         // löst KeyReference auf (Datei, Env, Vault, Framework-Secret-Store)
    logger:         $psr3Logger,          // optional
    events:         $psr14Dispatcher,     // optional
);
```

Caches werden pro Client über einen Namespace aus Client-Name und Issuer-Hash getrennt, sodass sich Instanzen auch bei
gemeinsam genutztem Cache-Backend nie überschneiden.

### 4.1 Konfiguration per Builder

```php
use Sritterkh\OAuth\ClientAuth\PrivateKeyJwt;
use Sritterkh\OAuth\Extension\{Dpop, PushedAuthorizationRequests};
use Sritterkh\OAuth\Key\KeyReference;
use Sritterkh\OAuth\Profile\Profiles;
use Sritterkh\OpenIdConnect\RelyingParty;
use Sritterkh\OpenIdConnect\RelyingPartyConfiguration;

$config = RelyingPartyConfiguration::builder('frontend')
    ->issuer('https://id.example.com/realms/main')          // Discovery (OIDC Discovery / RFC 8414)
    ->clientId('website-frontend')
    ->clientAuthentication(new PrivateKeyJwt(KeyReference::file('/etc/oidcauthentication/frontend.jwk')))
    ->redirectUri('https://www.example.com/auth/callback')
    ->postLogoutRedirectUri('https://www.example.com/')
    ->backChannelLogoutUri('https://www.example.com/auth/backchannel-logout')
    ->profile(Profiles::fapi2Security())                    // aktiviert PAR + verlangt DPoP oder mTLS
    ->enable(new Dpop())
    ->build();                                              // wirft ProfileViolationException bei Verstößen

$rp = RelyingParty::create($config, $environment);
```

### 4.2 Konfiguration per Array

Für Frameworks, deren Konfiguration aus YAML, Datenbank oder Formularen kommt. Das Array-Schema ist versioniert und wird
gegen eine JSON-Schema-Definition validiert (die auch die Framework-UIs für Formularvalidierung nutzen können).

```php
$config = RelyingPartyConfiguration::fromArray('frontend', [
    'schema'   => 1,
    'issuer'   => 'https://id.example.com/realms/main',
    'client'   => [
        'id'             => 'website-frontend',
        'authentication' => ['method' => 'private_key_jwt', 'key' => 'file:///etc/oidcauthentication/frontend.jwk'],
    ],
    'redirect_uri' => 'https://www.example.com/auth/callback',
    'profiles'     => ['fapi2-security'],
    'extensions'   => [
        'dpop' => ['algorithm' => 'ES256'],
    ],
]);
```

Erweiterungen registrieren ihren Array-Schlüssel und ihr Teilschema über eine `ExtensionFactory`, sodass auch
Drittanbieter-Module per Array konfigurierbar sind.

### 4.3 Metadaten-Quellen

- **Discovery** (Standard): `issuer` → `/.well-known/openid-configuration` bzw. `/.well-known/oauth-authorization-server`,
  strikte Prüfung `issuer`-Gleichheit, Caching über PSR-16 mit konfigurierbarer TTL.
- **Statisch**: vollständige Metadaten im Config-Array (für IdPs ohne Discovery oder abgeschottete Umgebungen).
- **Dynamische Registrierung**: `client.registration = dynamic` mit optionalem Initial Access Token. Das Ergebnis
  (Client-ID, Secret, Registration Access Token) persistiert ein vom Framework bereitgestellter `RegistrationStore`.

### 4.4 Geheimnisse und Schlüssel

Die Konfiguration enthält nur `KeyReference`/`SecretReference` (`file://`, `env://`, `inline:` nur in Tests). Der
`KeyProvider` der Umgebung löst sie auf. Damit können Frameworks ihre eigenen Secret-Stores anbinden (Symfony Secrets,
TYPO3-Encryption, WP-Konstanten). Schlüsselrotation: mehrere Schlüssel pro Referenz mit `kid`. Die öffentlichen Schlüssel
des Clients liefert `$rp->publicJwks()`, damit das Framework einen `jwks_uri` bereitstellen kann.

## 5. Interne Struktur der Kernbibliotheken

### 5.1 Namespaces

```
Sritterkh\OAuth\
├── Client\            OAuthClient (Fassade), ClientConfiguration, Builder
├── Metadata\          AuthorizationServerMetadata, MetadataResolver (Discovery, Static, Cached)
├── Grant\             AuthorizationCode, RefreshToken, ClientCredentials, DeviceCode, TokenExchange, JwtBearer
├── ClientAuth\        ClientAuthenticator-Interface; None, ClientSecretBasic, ClientSecretPost,
│                      ClientSecretJwt, PrivateKeyJwt, TlsClientAuth, SelfSignedTlsClientAuth
├── Extension\         Pkce, Par, Jar, Dpop, Mtls, Rar, StepUp, IssuerIdentification
├── Pipeline\          Stufen und Contributor-Interfaces (siehe 5.2)
├── Token\             TokenSet, AccessToken, RefreshToken, TokenType
├── Introspection\  Revocation\  Registration\
├── Transaction\       AuthorizationTransaction, TransactionStore
├── Profile\           SecurityProfile, Rule, EffectivePolicy, Built-in-Profile
├── Key\               KeyReference, KeyProvider
├── Http\              Environment, Transport (Request-Bau, Antwort-Parsing, DPoP-Nonce-Retry)
└── Exception\

Sritterkh\OpenIdConnect\
├── RelyingParty, RelyingPartyConfiguration
├── Discovery\         ProviderMetadata, WebFinger
├── IdToken\           IdToken, IdTokenValidator (Core §3.1.3.7 vollständig)
├── UserInfo\          UserInfoClient (JSON, signiert, verschlüsselt)
├── Claims\            ClaimsRequest, StandardClaims, AggregatedClaimsResolver
├── Logout\            EndSessionRequest, FrontChannelLogoutValidator, BackChannelLogoutHandler, LogoutTokenValidator
├── Session\           SessionBinding (iss, sub, sid), SessionManagement (check_session_iframe)
├── Registration\      OIDC-Registrierungsmetadaten
├── Prompt\            Prompt-Enum inkl. create
└── Acr\               EapAcr, Amr
```

### 5.2 Erweiterungsmechanismus: Pipeline mit Contributors

Jeder Protokollablauf ist eine Folge klar definierter **Stufen**. Ein Modul implementiert die Contributor-Interfaces der
Stufen, in die es eingreifen muss. Der Builder sammelt die Contributors aller aktiven Module und sortiert sie nach Priorität.

| Stufe | Interface | Beispiele |
|---|---|---|
| Authorization Request aufbauen | `AuthorizationRequestContributor` | PKCE, Nonce, RAR, `prompt=create`, ACR, Claims |
| Authorization Request zustellen | `AuthorizationRequestTransport` (genau einer) | Redirect (Standard), JAR, PAR, PAR + JAR |
| Authorization Response prüfen | `AuthorizationResponseValidator` | State, RFC 9207 `iss`, Fehler-Mapping |
| Token Request aufbauen | `TokenRequestContributor` | PKCE-Verifier, RAR, Resource |
| Client authentifizieren | `ClientAuthenticator` (genau einer) | `private_key_jwt`, mTLS |
| HTTP-Request signieren/binden | `OutgoingRequestDecorator` | DPoP-Proof, mTLS-Endpoint-Aliase |
| Token Response prüfen | `TokenResponseValidator` | ID Token, `token_type`-Prüfung (DPoP), Scope |
| Resource Request | `ResourceRequestDecorator` | Bearer (RFC 6750), DPoP |
| Resource Response deuten | `ResourceResponseInterpreter` | RFC 9470 → `StepUpRequiredException`, DPoP-Nonce |

```php
interface Extension
{
    /** Eindeutiger Schlüssel, z. B. "dpop"; dient auch Profilen und dem Array-Schema. */
    public static function key(): string;

    /** Prüft die eigene Konfiguration gegen die effektive Policy und die Server-Metadaten. */
    public function validate(EffectivePolicy $policy, ?AuthorizationServerMetadata $metadata): ViolationList;

    /** @return iterable<object> Contributor-Instanzen für die Pipeline-Stufen */
    public function contributors(ExtensionContext $context): iterable;
}
```

Eigene Erweiterungen (z. B. ein proprietärer IdP-Parameter oder JARM) werden genauso implementiert und mit
`->enable(new MyExtension())` aktiviert, ohne Code der Bibliothek anzufassen.

### 5.3 Öffentliche API: Fassaden pro Fähigkeit

Statt eines God-Objects gibt die Fassade fokussierte Dienste zurück:

```php
$oauth->authorizationCode();  // start(), complete()
$oauth->refresh($tokenSet);
$oauth->clientCredentials($scopes);
$oauth->deviceAuthorization(); // start(), poll() – ein Poll-Schritt pro Aufruf, Framework steuert die Schleife
$oauth->tokenExchange();
$oauth->jwtBearer();
$oauth->introspection();
$oauth->revocation();
$oauth->resourceRequest($tokenSet); // dekoriert PSR-7-Requests mit Bearer/DPoP, deutet 401/403
```

`RelyingParty` erweitert das um OIDC: `authorize()`, `handleCallback()`, `userInfo()`, `endSession()`,
`frontChannelLogout()`, `backChannelLogout()`, `initiateLogin()`.

## 6. Integrationsvertrag: was das Framework bereitstellt

Die Bibliothek erzeugt URLs und Antworten, öffnet aber nie selbst Endpunkte. Das Framework routet und übergibt einen
PSR-7 `ServerRequestInterface` an den passenden Handler.

| Endpunkt (vom Framework bereitzustellen) | Handler | Ergebnis |
|---|---|---|
| Login-Start (eigene Route/Aktion) | `$rp->authorize(...)` | `AuthorizationRedirect` (URL + Transaktion) |
| `redirect_uri` (Callback, GET oder `form_post`) | `$rp->handleCallback($request, $store)` | `AuthenticationResult` |
| `initiate_login_uri` (Third-Party-Initiated Login) | `$rp->initiateLogin($request)` | Parameter für `authorize()` |
| `post_logout_redirect_uri` | `$rp->completeEndSession($request, $store)` | Validierter State |
| `frontchannel_logout_uri` | `$rp->frontChannelLogout($request)` | `LogoutRequest` (iss, sid) |
| `backchannel_logout_uri` | `$rp->backChannelLogout($request)` | `LogoutRequest` (iss, sub, sid) + PSR-7-Antwort |
| `jwks_uri` des Clients (optional) | `$rp->publicJwks()` | JWKS-Array |

**Bereitstellen muss das Framework außerdem:**

- `TransactionStore` – speichert die `AuthorizationTransaction` (State, Nonce, PKCE-Verifier, DPoP-Schlüssel-Referenz,
  erwartete `max_age`/ACR, Issuer) bis zum Callback, typischerweise in der Session, verschlüsselt im Cookie oder in der DB.
  Schlüssel ist der `state`, damit parallele Logins in mehreren Tabs funktionieren. Transaktionen sind einmalig
  konsumierbar und laufen ab.
- **Session-Bindung** – nach dem Login speichert das Framework die `SessionBinding` (iss, sub, sid) an seiner lokalen
  Session, damit es bei Front- und Back-Channel-Logout die richtigen Sessions beenden kann.
- **Token-Persistenz** – die Bibliothek gibt ein `TokenSet` zurück (bei DPoP inkl. Schlüssel-Referenz). Ob und wo es
  gespeichert wird, entscheidet das Framework. Für automatisches Refresh gibt es einen optionalen `TokenStore`-Vertrag.

### 6.1 Ablauf Login (vereinfacht)

```mermaid
sequenceDiagram
    participant B as Browser
    participant F as Framework
    participant L as php-openid
    participant OP as OpenID Provider
    B->>F: GET /login
    F->>L: authorize(AuthenticationRequest)
    L->>OP: PAR (falls aktiv), DPoP/mTLS gebunden
    L-->>F: AuthorizationRedirect(url, transaction)
    F->>F: TransactionStore.save(transaction)
    F-->>B: 302 url
    B->>OP: Authentifizierung
    OP-->>B: 302 redirect_uri?code&state&iss
    B->>F: GET /auth/callback
    F->>L: handleCallback(PSR-7 Request, TransactionStore)
    L->>OP: Token Request (+ private_key_jwt, DPoP)
    L->>L: ID-Token-, iss-, nonce-, at_hash-Validierung
    L-->>F: AuthenticationResult(idToken, tokens, sessionBinding)
    F->>F: Benutzer zuordnen, lokale Session
```

## 7. Fehlerbehandlung

### 7.1 Exceptions als primärer Vertrag

Alle Methoden der Kernbibliotheken werfen bei Fehlern typisierte Exceptions. Alle implementieren das Marker-Interface
`Sritterkh\OAuth\Exception\OAuthException` und liefern:

- `errorCode(): ErrorCode` – stabiler, maschinenlesbarer Enum (Teil der BC-Zusage)
- `isUserFacing(): bool` und `publicMessage(): string` – was gefahrlos dem Endnutzer gezeigt werden darf
- `context(): array` – Details fürs Logging (nie Tokens oder Secrets)

```
OAuthException (Interface)
├── ConfigurationException
│   ├── ProfileViolationException        Liste aller Verstöße, nicht nur des ersten
│   └── ProviderIncompatibleException    z. B. FAPI verlangt PAR, OP bietet keinen PAR-Endpoint
├── ProtocolErrorException               Fehlerantwort des Servers: error, error_description, error_uri
│   ├── AccessDeniedException
│   ├── InteractionRequiredException     login_required, consent_required, account_selection_required …
│   └── InvalidGrantException
├── SecurityValidationException          Sicherheitsrelevante Prüfung gescheitert (nie Details an Nutzer)
│   ├── StateMismatchException
│   ├── IssuerMismatchException          inkl. RFC 9207 Mix-Up-Schutz
│   ├── InvalidIdTokenException          mit Reason-Enum (Signatur, aud, exp, nonce, at_hash …)
│   └── ReplayDetectedException
├── StepUpRequiredException              RFC 9470: liefert geforderte acr_values / max_age für neuen authorize()
├── TransactionException                 Transaktion unbekannt, abgelaufen oder bereits verwendet
└── TransportException                   Netzwerkfehler, ungültiges JSON, Metadaten nicht erreichbar
```

Zustände, die keine Fehler sind (Device Flow `authorization_pending`/`slow_down`, DPoP-Nonce-Retry), werden als
Ergebnis-Objekte bzw. intern behandelt, nicht als Exceptions.

### 7.2 Fehler in Endpunkten

Die Integrationen fangen `OAuthException` an ihren Endpunkten und übersetzen sie in das native Format des Frameworks:
eine Weiterleitung mit Fehlercode (`oidcauthentication_error=<ErrorCode>`) und eine übersetzte Meldung, Details nur im
Log. Für Endpunkte mit spezifikationsdefinierter HTTP-Antwort (Back-Channel-Logout: `200`/`400` mit JSON-Fehler und
`Cache-Control: no-store`) liefern sie die Antwort direkt.

## 8. Security-Profile

### 8.1 Modell

Ein Profil ist ein **deklaratives Regelwerk** über Einstellungen und Module. Mehrere Profile lassen sich kombinieren; der
Builder verdichtet sie zu einer `EffectivePolicy`, die alle Komponenten zur Laufzeit befragen.

```php
interface SecurityProfile
{
    public function name(): string;

    /** @return list<SecurityProfile> Profile, auf denen dieses aufbaut */
    public function extends(): array;

    /** @return iterable<Rule> */
    public function rules(): iterable;
}
```

Regeltypen und ihre Verdichtung beim Kombinieren (es gilt immer die strengste Regel):

| Regel | Beispiel | Kombination |
|---|---|---|
| `Rule::allow(setting, values)` | Signatur-Algorithmen ∈ {PS256, ES256, EdDSA} | Schnittmenge |
| `Rule::require(extensionKey)` | `par` muss aktiv sein | Vereinigung |
| `Rule::requireOneOf(keys)` | `dpop` oder `mtls` | Vereinigung, Prüfung auf Erfüllbarkeit |
| `Rule::forbid(extensionKey / value)` | Client-Auth `client_secret_basic` verboten | Vereinigung |
| `Rule::min(setting, n)` / `Rule::max(setting, n)` | Clock-Skew ≤ 10 s | strengster Wert |
| `Rule::default(setting, value)` | DPoP-Algorithmus ES256, wenn nicht gesetzt | erstes Profil gewinnt, muss erlaubt sein |
| `Rule::custom(Constraint)` | eigene Prüfung über Konfiguration und Metadaten | alle werden ausgewertet |

Widersprechen sich Regeln (ein Profil verlangt, was ein anderes verbietet, oder eine Schnittmenge ist leer), schlägt
`build()` mit einer `ProfileViolationException` fehl.

### 8.2 Drei Prüfzeitpunkte

1. **Build-Zeit** – Konfiguration gegen Policy (fehlende Pflicht-Module, verbotene Auth-Methode, unzulässige Algorithmen).
2. **Metadaten-Zeit** – nach Discovery: unterstützt der OP, was das Profil verlangt (PAR-Endpoint,
   `authorization_response_iss_parameter_supported`, DPoP-Algorithmen)? Sonst `ProviderIncompatibleException`.
3. **Laufzeit** – Validatoren prüfen Server-Antworten gegen die Policy (Algorithmus des ID Tokens, `token_type=DPoP`,
   Pflicht-`iss` in der Authorization Response, Zeitfenster).

### 8.3 Mitgelieferte Profile

| Regel | Baseline (RFC 9700, Standard) | OAuth 2.1 | FAPI 2.0 Security | Legacy (explizit) |
|---|---|---|---|---|
| PKCE | S256 Pflicht | S256 Pflicht | S256 Pflicht | optional, `plain` erlaubt |
| Response Type | `code` | `code` | `code` | `code` |
| PAR | optional | optional | **Pflicht** | optional |
| JAR | optional | optional | optional | optional |
| Client-Authentifizierung | alle vertraulichen + `none` für Public Clients | wie Baseline | nur `private_key_jwt`, `tls_client_auth`, `self_signed_tls_client_auth` | alle |
| Sender-constrained Tokens | optional | optional | **DPoP oder mTLS Pflicht** | optional |
| RFC 9207 `iss` | prüfen, wenn vom OP angekündigt | wie Baseline | **Pflicht** | prüfen, wenn vorhanden |
| Signatur-Algorithmen | RS256, PS256, ES256, EdDSA (nie `none`) | wie Baseline | PS256, ES256, EdDSA | zusätzlich HS256 (mit Client Secret) |
| Redirect-URI | HTTPS, exakter Abgleich (Loopback für native Apps) | wie Baseline | HTTPS | HTTP erlaubt |
| Token im URL-Query | verboten | verboten | verboten | erlaubt |

Hinweise:
- OAuth 2.1 ist (Stand dieses Konzepts) ein IETF-Draft; das Profil wird gegen eine konkrete Draft-Version gepinnt und
  bei Veröffentlichung als RFC aktualisiert.
- FAPI 2.0 Message Signing wird nicht mitgeliefert, da es JARM voraussetzt. Es kann später als eigenes Profil auf
  `fapi2-security` aufbauen, sobald eine JARM-Erweiterung existiert.

### 8.4 Eigene Profile

```php
final class AcmeBankProfile implements SecurityProfile
{
    public function name(): string { return 'acme-bank'; }

    public function extends(): array { return [Profiles::fapi2Security()]; }

    public function rules(): iterable
    {
        yield Rule::allow(Setting::SigningAlgorithms, ['PS256']);
        yield Rule::require(Dpop::key());
        yield Rule::require(StepUp::key());
        yield Rule::custom(new RequireAcrValues([EapAcr::PhishingResistantHardware]));
    }
}
```

`$policy->describe()` liefert eine maschinenlesbare Beschreibung aller Regeln. Damit können Framework-UIs (TYPO3-Backend,
WP-Einstellungsseite) unzulässige Optionen ausgrauen und begründen, statt erst beim Speichern zu scheitern.

### 8.5 Aushandlung der sichersten Kombination

Nach der Discovery wählt der `SecurityNegotiator` aus den Schnittmengen von Konfiguration, Profilen, vorhandenen
Zugangsdaten und Server-Metadaten jeweils die stärkste Option: Client-Authentifizierung (z. B. `private_key_jwt` vor
`client_secret_jwt` vor `client_secret_basic`), Assertion-Algorithmus, PKCE-Methode und RFC-9207-Pflicht. Grundlage ist
ein zentrales `SecurityRanking` (0–100 je Option). PAR (RFC 9126) wird verwendet, sobald der Server es anbietet
(abschaltbar über `pushed_authorization_requests`, erzwingbar über `require_pushed_authorization_requests`). Mit `AutomaticClientAuthentication` (Array-Methode `auto`) hinterlegen
Administratoren nur Zugangsdaten; die Methode wird ausgehandelt. Erweiterungen (PAR, DPoP, …) tragen ihre
Entscheidungen in `NegotiatedSecurity::$extensions` ein.

### 8.6 Security-Scorer

Der `SecurityScorer` bewertet Konfiguration, Server und ausgehandeltes Ergebnis und liefert einen `SecurityReport`
(Score 0–100, Rating, Note A–F) mit Findings. Jedes Finding hat eine stabile ID (Übersetzungsschlüssel), ein Rating,
ein Subjekt (Einstellung oder Server-Eigenschaft, damit UIs es neben dem Formularfeld zeigen können), eine Empfehlung
und eine Spezifikationsreferenz. `OptionRatings` bewertet einzelne Auswahloptionen für Formulare. Weitere Checks
(z. B. aus OpenID Connect oder eigene Unternehmensrichtlinien) werden per `withCheck()` ergänzt.

## 9. Ausgewählte Sicherheitsdetails

- **Mix-Up-Schutz:** Die Transaktion speichert den Issuer. Der Callback prüft `iss` (RFC 9207) bzw. den ID-Token-Issuer
  gegen genau diesen Wert. Bei mehreren Clients im Projekt ist das zentral.
- **DPoP:** Die Schlüssel werden pro Token-Set erzeugt und ihre Referenz am `TokenSet` gehalten. Server-Nonces
  (`use_dpop_nonce`) werden pro Server gecacht, der Request wird automatisch genau einmal wiederholt.
- **mTLS:** PSR-18 erlaubt keine Zertifikate pro Request. Deshalb gibt es einen `MtlsHttpClientFactory`-Vertrag mit
  Adaptern für Symfony HttpClient und Guzzle. Die Endpoint-Aliase (`mtls_endpoint_aliases`, RFC 8705 §5) werden automatisch
  verwendet.
- **Replay-Schutz:** Die `jti` von Logout Tokens und DPoP-Nonces liegen im PSR-16-Cache mit TTL bis zum Ablauf.
- **Zeit:** Ausschließlich PSR-20-Clock, konfigurierbarer und durch Profile begrenzter Clock-Skew.
- **Zufall:** `random_bytes()`, mindestens 256 Bit Entropie für State, Nonce und PKCE-Verifier.
- **Logging:** Tokens, Codes, Secrets und Assertions werden nie geloggt, nur gekürzte Hashes zur Korrelation.

## 10. Qualität, Tests und Konformität

- **PSR:** PSR-4 (Autoloading), PER Coding Style 2.0 (Nachfolger von PSR-12), PSR-3, -6/-16, -7, -11 (nur
  Integrationen), -14, -15 (Integrationen), -17, -18, -20.
- **Statische Analyse:** PHPStan auf höchster Stufe mit strikten Regeln und Generics-Annotationen.
- **Tests:**
  - Unit-Tests (PHPUnit) mit Attribut `#[Spec('RFC9449', '4.3')]` an jeder Regel, daraus eine generierte
    Compliance-Matrix in der Dokumentation.
  - Mutation Testing (Infection) für alle Validatoren mit hohem MSI-Ziel.
  - Integrationstests gegen Keycloak und `node-oidc-provider` (deckt FAPI 2.0, DPoP, PAR, JAR, Logout-Specs ab) in Docker.
  - **OpenID Foundation Conformance Suite** in CI für RP-Profile (Basic, Config, Dynamic, Form Post, Logout) und FAPI 2.0
    RP. Ziel ist eine offizielle OpenID-RP-Zertifizierung. Umgesetzt in `conformance/`: vollautomatisch ohne Browser,
    Erwartungen je Testmodul versioniert. Abgedeckt sind Basic, Form Post, Config, Dynamic (mit JAR per Referenz),
    die Logout-Pläne und der FAPI-2.0-Security-Profile-RP-Plan (DPoP); Session Management braucht einen echten Browser.
- **BC-Zusage:** SemVer. Alles ohne `@internal` ist öffentliche API. `ErrorCode`-Werte und das Array-Schema sind
  versioniert.
- **Plattform:** PHP ≥ 8.4, getestet gegen alle unterstützten Minor-Versionen.

## 11. Framework-Integrationen

### 11.1 Priorität

1. **TYPO3** (Frontend- und Backend-Benutzer) – umgesetzt; hat die Integrations-API vor 1.0 validiert.
2. Danach nach Aufwand und Nutzen („lowest hanging fruit first“): WordPress (umgesetzt), Symfony (Kern umgesetzt), Laravel (Kern umgesetzt), Contao (Kern umgesetzt),
   Shopware, Drupal, Mautic, Magento, Matomo, Nextcloud. Symfony zuerst unter den neuen, weil Contao, Shopware und
   Mautic darauf aufbauen und Drupal dieselben Komponenten nutzt.

Gemeinsame Bausteine liegen in `sritterkh/integration-kit`: Zugangsbedingungen auf Claims, das Zeilenformat der
Mapping-Felder, Verschlüsselung gespeicherter Geheimnisse sowie verschlüsselte Transaktions- und Status-Cookies.

Claims werden in allen Integrationen über Referenzen angesprochen (`ClaimSet`): ohne Präfix die zusammengeführten
Claims aus ID Token und UserInfo-Antwort (UserInfo hat Vorrang), mit `id_token:`, `userinfo:` oder `access_token:` die
Claims genau einer Quelle, verschachtelte Claims mit Punkt (`access_token:realm_access.roles`). Access-Token-Claims
liefert `openid-connect` nur für als JWT ausgestellte Access Tokens (RFC 9068) und nur mit der Option
`access_token_claims`: Signatur mit einem asymmetrischen Schlüssel des Providers, `iss`, `exp`, `nbf` und `typ` werden
geprüft, die Audience nicht (sie benennt den Resource Server). Die Integrationen schalten die Option ein, sobald ein
Mapping eine `access_token:`-Referenz enthält. In `claims()` fließen Access-Token-Claims nie ein.

| | TYPO3 (FE + BE) | Symfony | WordPress |
|---|---|---|---|
| Versionen | 13 LTS, 14 | 6.4 LTS, 7.x | 6.x |
| Konfiguration | Site Sets und Site-Config (FE), Records bzw. Extension-Config (BE) | Bundle-Config (`oauth.clients.<name>`) | Einstellungsseite, mehrere Provider |
| Login | Authentication-Service + Backend-`LoginProvider` | Security-Authenticator | `authenticate`-Filter |
| Endpunkte | PSR-15-Middleware | Route-Loader | Rewrite-Rules / REST-Routes |
| HTTP | Guzzle aus dem Core (PSR-18) | Symfony HttpClient (PSR-18, mTLS) | eigener scoped HTTP-Client oder `wp_remote_*`-Adapter |
| Cache | Caching-Framework | `cache.app` | Transients-Adapter |
| Logout | `fe_sessions`/`be_sessions` | Logout-Listener, Session-Registry | Session-Tokens |

### 11.2 Anspruch: Aushängeschild

Die Integrationen sollen in Code-Qualität, Konfigurierbarkeit, Dokumentation und Testabdeckung Referenzcharakter für
das jeweilige Ökosystem haben. Konkret heißt das:

- **Aufbau nach Framework-Konvention, nicht nach Monorepo-Konvention.** Jede Integration sieht für Entwickler des
  jeweiligen Frameworks so aus, wie sie es von einer erstklassigen Erweiterung erwarten (Details unten).
- **Konfigurierbarkeit über die nativen Mechanismen** des Frameworks, mit Validierung, sinnvollen Defaults und
  profilabhängigem Ausgrauen unzulässiger Optionen in Admin-Oberflächen.
- **Testabdeckung:** ≥ 90 % Zeilenabdeckung, Mutation Testing für sicherheitsrelevante Klassen, Funktionstests mit dem
  Test-Framework des jeweiligen Systems sowie End-to-End-Tests (Playwright) gegen `node-oidc-provider` und Keycloak für
  Login, Logout, Step-up und Mehrfach-Provider.
- **Statische Analyse** auf höchster Stufe mit den passenden Framework-Erweiterungen (`saschaegerer/phpstan-typo3`,
  `phpstan/phpstan-symfony`, `szepeviktor/phpstan-wordpress`).
- **Vollwertige Dokumentation im nativen Format** des Ökosystems (siehe 12.4), inklusive Installation,
  Konfigurationsreferenz, Rezepten für typische IdPs (Keycloak, Entra ID, Okta, Auth0, Zitadel …), Sicherheitshinweisen,
  Upgrade-Guide und Troubleshooting.
- **Barrierefreiheit und i18n:** Alle Oberflächen und Meldungen mindestens auf Deutsch und Englisch, Formulare nach WCAG 2.2.

### 11.3 TYPO3-Extension (`sritterkh/typo3-oidcauthentication`, Extension Key `oidcauthentication`)

**Entscheidungen:** TYPO3 13 LTS und 14; Provider als Datensätze mit eigenem Backend-Modul **und** zusätzlich
nur lesbar „as code“; Benutzeranlage pro Provider konfigurierbar; OIDC-Login im Backend neben dem Passwort-Login, der
global oder pro Benutzergruppe abschaltbar ist; PAR wird unterstützt (ausgehandelt durch `oauth-client`).

#### Provider-Quellen

| Quelle | Inhalt | Bearbeitung |
|---|---|---|
| Tabelle `tx_oidcauthentication_provider` (Root-Ebene) | Issuer, Client-ID, Authentifizierung (Standard `auto`), Secret/Schlüssel, Profile, Sicherheitseinstellungen, Scopes, Kontext (Frontend/Backend/beides), Provisioning, Claim- und Gruppen-Mapping, Button-Beschriftung | Backend-Modul „php-openid“ (FormEngine) |
| `config/system/oidcauthentication.yaml` (Pfad konfigurierbar) | dieselben Provider im Array-Schema von `openid-connect` plus TYPO3-Schlüssel | nur lesbar, im Modul als „as code“ gekennzeichnet |
| Site Set `oidcauthentication/frontend` | welche Provider eine Site im Frontend anbietet, Zielseiten nach Login/Logout | Site-Settings-Editor |

Ein `ProviderRepository` führt beide Quellen zusammen (eindeutiger `identifier`) und erzeugt daraus pro Provider eine
`RelyingPartyConfiguration`. Secrets in Datensätzen werden mit einem aus dem TYPO3-`encryptionKey` abgeleiteten
Schlüssel (libsodium) verschlüsselt gespeichert oder als `env://`-Referenz hinterlegt; ein `Typo3KeyProvider`
löst beides auf. Schlüssel liegen als Dateien (`file://`) oder in Umgebungsvariablen, nie im Klartext in der Datenbank.

#### Umgebung

PSR-18 über den Guzzle-Client des Cores (`GuzzleClientFactory`), PSR-17 über die Factories des Cores, PSR-16 über einen
Adapter auf einen eigenen Cache `oauth` des Caching-Frameworks, PSR-3 über das Logging-Framework.

#### Abläufe

- **Endpunkte Frontend:** PSR-15-Middleware unter `/_oidcauthentication/{provider}/login|callback|initiate` relativ zur Site-Basis.
  Redirect-URI je Site: `https://<site>/_oidcauthentication/{provider}/callback`.
- **Endpunkte Backend:** eigene Backend-Routen (öffentlich, vor der Authentifizierung) für Login-Start und Callback.
- **Transaktionen:** Im Backend gibt es vor dem Login keine Session. Deshalb werden Transaktionen in Frontend und
  Backend einheitlich in einem verschlüsselten, HttpOnly-, Secure-, SameSite=Lax-Cookie gehalten, an den Browser
  gebunden, einmal verwendbar und zeitlich begrenzt.
- **Login:** Der Callback validiert alles mit `openid-connect` und übergibt das Ergebnis an einen TYPO3-
  Authentication-Service (`getUserFE/authUserFE`, `getUserBE/authUserBE`). So durchläuft der Login die regulären
  TYPO3-Mechanismen (Session-Fixation-Schutz, Hooks, Logging, Rate Limiting), statt sie zu umgehen.
- **Backend-LoginProvider:** zeigt die Provider-Buttons neben dem Passwort-Login. Der Passwort-Login ist abschaltbar:
  global (Extension-Einstellung) oder für Benutzer bestimmter Gruppen (Feld an `be_groups`). Pro Provider lässt sich für
  das Backend eine Mindest-Authentifizierungsstärke (`acr`, z. B. EAP `phr`) erzwingen.

#### Benutzer und Identitäten

- Tabelle `tx_oidcauthentication_identity`: Kontext, Benutzer-UID, Provider, **Issuer + Subject** (eindeutig), letzte Anmeldung.
  Die Zuordnung erfolgt ausschließlich darüber; Zuordnung über eine *verifizierte* E-Mail ist pro Provider optional
  (Standard: aus) und wird beim ersten Treffer dauerhaft als Identität gespeichert.
- Provisioning pro Provider: `create`, `link` oder `create_and_link`; Frontend mit Speicherordner und Standardgruppen,
  Backend mit Standardgruppen. Claim-Mapping auf eine Positivliste von Feldern; sicherheitskritische Felder (`admin`,
  `password`, `disable`, Mount-Points, …) sind nie über Claims setzbar. Gruppen-Mapping: Claim-Wert → Gruppen-UID,
  wahlweise ergänzend oder synchronisierend.
- `tx_oidcauthentication_session`: Session-Bindung (Issuer, Subject, `sid`, Session-ID-Hash) für Front-/Back-Channel-Logout.

#### Backend-Modul und Werkzeuge

Liste aller Provider (Datensätze und „as code“) mit Note des Security-Scorers, ausgehandelten Optionen, Findings mit
Empfehlungen, Verbindungstest (Discovery), angezeigten Redirect-URIs und öffentlichen Client-Schlüsseln zum
Registrieren. Zusätzlich CLI-Befehl `oidcauthentication:assess` (z. B. für CI/Monitoring) und Eintrag im Reports-Modul.

#### Aufbau

```
typo3/
├── Classes/
│   ├── Authentication/      Authentication-Services (FE, BE), Passwort-Login-Sperre
│   ├── Backend/             LoginProvider, Controller des Moduls
│   ├── Command/             oidcauthentication:assess
│   ├── Configuration/       ProviderRepository, Datensatz- und YAML-Quelle, Mapping auf RelyingPartyConfiguration
│   ├── Environment/         Factory für Environment, Cache-Adapter, Typo3KeyProvider, Secret-Verschlüsselung
│   ├── Http/                Middlewares (Frontend-Endpunkte), Backend-Routen-Controller, Transaktions-Cookie
│   ├── Provisioning/        IdentityRepository, UserProvisioner, Claim- und Gruppen-Mapping
│   └── Report/              Status-Provider für das Reports-Modul
├── Configuration/
│   ├── Backend/             Modules.php, Routes.php
│   ├── Sets/Frontend/       config.yaml, settings.definitions.yaml
│   ├── TCA/                 tx_oidcauthentication_provider, tx_oidcauthentication_identity, Overrides für be_groups/fe_users
│   ├── RequestMiddlewares.php, Services.yaml, Icons.php
├── Resources/Private/{Language,Templates,Layouts,Partials}, Resources/Public/Icons
├── Tests/{Unit,Functional}  typo3/testing-framework, Login-Abläufe gegen den FakeOpenIdProvider
├── Documentation/           reStructuredText für docs.typo3.org
├── composer.json, ext_emconf.php, ext_localconf.php, ext_tables.sql
```

Veröffentlichung in TER über `typo3/tailor` in der Release-Pipeline. Coding Guidelines und Konventionen des TYPO3-Cores
werden eingehalten, soweit sie nicht im Widerspruch zu PER-CS stehen.

### 11.4 Symfony-Bundle (`sritterkh/symfony-bundle`)

Aufbau nach den *Symfony Bundle Best Practices*: `AbstractBundle` mit `configure()`/`loadExtension()`, `config/`
(`services.php`, `routes.php`), `src/`, `tests/` (Unit sowie funktional mit Test-Kernel), `docs/index.rst` im
Symfony-Dokumentationsformat, Flex-Recipe in `symfony/recipes-contrib`.

Umgesetzt (Symfony 7.4 und 8): Provider im Array-Schema von `openid-connect` unter `sritterkh_openid.providers`, eine
Authenticator-Factory `openid` für `security.yaml` (auch Entry Point), Routen für Login, Callback, Third-Party-Login,
Rückkehr vom Logout und Request Objects per Referenz, Transaktionen im verschlüsselten Cookie (Schlüssel aus
`kernel.secret`), Zugangsbedingungen aus dem Integration-Kit, Benutzer über den User-Provider der Firewall, einen
eigenen `OpenIdUserLoader` oder rein aus Claims mit Rollen-Mapping, RP-initiierter Logout und der Befehl
`sritterkh:openid:assess`. Offen: Back- und Front-Channel-Logout (Session-Registry), Flex-Recipe.

### 11.5 WordPress-Plugin (`sritterkh/wordpress-oidcauthentication`)

Aufbau nach dem *WordPress Plugin Handbook*: Haupt-Plugin-Datei mit Header, `readme.txt` im wordpress.org-Format
(zusätzlich `README.md` für GitHub), `uninstall.php`, `languages/` mit Text-Domain, Einstellungsseite über die
Settings API, Nonces und Capability-Checks durchgängig. Der Code bleibt PSR-4 und PER-CS. Zusätzlich laufen die
Sicherheits-Sniffs der WordPress Coding Standards und der offizielle *Plugin Check*. Gebaut wird mit PHP-Scoper (Plugins
teilen sich einen globalen Autoloader), getestet mit `wp-env` und `wp-phpunit`, deployt per Action ins
wordpress.org-SVN.

### 11.6 Laravel-Paket (`sritterkh/laravel-openid`)

Aufbau nach Laravel-Konvention: auto-discovered `OpenIdServiceProvider`, `config/openid.php` (veröffentlichbar),
`routes/`, `database/migrations/` (über `publishesMigrations`), `lang/` (de, en), Tests mit Orchestra Testbench,
PHPStan mit Larastan. Laravel 13; Laravel 12 ist ausgeschlossen, weil es `brick/math` unter 0.15 verlangt,
`web-token/jwt-library` 5 aber 0.18 oder neuer.

Umgesetzt: Provider im Array-Schema von `openid-connect` (ein Provider direkt aus Umgebungsvariablen), Login über den
Session-Guard (pro Provider wählbar), Callback auch als Cross-Site-POST ohne CSRF-Token, gebunden über das
verschlüsselte Transaktions-Cookie (Schlüssel aus `APP_KEY`), Zugangsbedingungen, Benutzer des Eloquent-User-Providers
verknüpft über Issuer und Subject (Tabelle `openid_identities`, polymorph), optional über verifizierte E-Mail-Adresse
verknüpft und beim ersten Login angelegt, eigener `UserResolver`, Event `OpenIdAuthenticated` (z. B. für Rollen),
RP-initiierter Logout und der Befehl `openid:assess`.

Laravels globale Helfer (`__()`) kollidieren mit WordPress; das Paket wird deshalb nicht in der gemeinsamen
Installation des Monorepos, sondern isoliert installiert, getestet und analysiert. Offen: Back- und
Front-Channel-Logout, Blade-Komponente für die Login-Buttons.

### 11.7 Contao-Bundle (`sritterkh/contao-oidcauthentication`)

Baut auf dem Symfony-Bundle auf, wie im Konzept vorgesehen. Contao 5.7 und 6. Ein Contao-Manager-Plugin registriert
die Bundles und Routen und hängt den Authenticator per `getExtensionConfig('security')` in die Firewalls
`contao_frontend` und `contao_backend`; Contaos Login bleibt Entry Point. Contao wählt die Firewall über das
Routen-Attribut `_scope`, daher hat jede Firewall einen eigenen Routen-Satz (Option `routes` des Authenticators, im
Symfony-Bundle dafür ergänzt). Provider stehen in `sritterkh_openid.providers`, die Contao-Optionen pro Kontext in
`contao_oidcauthentication.providers`.

Umgesetzt: Mitglieder und Backend-Benutzer verknüpft über Issuer und Subject (`tl_oidcauthentication_identity`),
angelegt oder nur verknüpft, optional über verifizierte E-Mail-Adresse; Zugangsbedingungen, Gruppen-Mapping mit
Synchronisation und Felder aus Claim-Referenzen; Laden über Contaos User-Provider, damit User-Checker und
Zwei-Faktor-Authentifizierung greifen; Button auf der Backend-Login-Seite (Login-Menü, neben Passkeys) und
Inhaltselement für die Website; RP-initiierter Logout. Contao bringt globale Funktionen mit und wird wie Laravel
isoliert installiert und getestet. Offen: Back-Channel-Logout, Anzeige verknüpfter Identitäten im Backend,
Provider-Pflege im Backend.

## 12. Repository-, CI- und Dokumentationsstandards

### 12.1 Jedes Paket ist ein vollwertiges Repository

Nach dem Split muss jedes Paket für sich bestehen. Jedes Paket enthält daher:

- `README.md` mit Status-Badges (siehe 12.3), Kurzbeschreibung, Installation, Minimalbeispiel und Links zur Dokumentation
- `LICENSE`, `CHANGELOG.md` (Keep a Changelog), eigene `composer.json`
- `phpunit.xml.dist`, damit die Tests im Split-Repo eigenständig laufen
- `.gitattributes` mit `export-ignore` für Tests und Tooling (schlanke Dist-Archive)
- `.github/workflows/close-pull-request.yml`: Split-Repos sind read-only; Pull Requests werden freundlich ins Monorepo
  umgeleitet

### 12.2 GitHub Actions nach Best Practices

| Workflow | Inhalt |
|---|---|
| `ci.yml` | Coding Style, PHPStan, Tests mit Coverage (Codecov), Composer-Validierung, Monorepo-Konsistenz |
| `ci.yml` → Job `packages` | Matrix je Paket × PHP-Version (8.4 bis aktuell) × Abhängigkeiten (`lowest`/`highest`). Jedes Paket wird **isoliert** in seinem Verzeichnis installiert und getestet, genau wie nach dem Split |
| `mutation.yml` | Infection auf Pull Requests (nur geänderte Dateien) und vollständig auf `main` |
| `security.yml` | `composer audit` (täglich und bei Änderungen an Abhängigkeiten), Workflow-Analyse mit `zizmor` |
| `split.yml` | Subtree-Split in die Paket-Repos bei Push auf `main` und bei Tags |
| `release.yml` (ab erstem Release) | GitHub-Release aus dem Changelog, TER-Upload, wordpress.org-Deploy |

Grundsätze für alle Workflows:

- Actions auf **Commit-SHA gepinnt** (mit Versionskommentar), aktualisiert durch Dependabot
- `permissions: {}` als Default, pro Job nur die minimal nötigen Rechte; kein `pull_request_target` (einzige
  Ausnahme: der Close-Workflow der Split-Repos, der keinen Code auscheckt)
- Ein aggregierender Job „CI passed“ als einziger Pflicht-Check für die Branch-Protection, unabhängig von Matrix-Änderungen
- `persist-credentials: false` beim Checkout, `concurrency` mit Abbruch veralteter Läufe, `timeout-minutes` pro Job
- Composer-Cache, `fail-fast: false` in Matrizen
- Dependabot für `composer` und `github-actions`
- Branch-Protection auf `main` mit Pflicht-Checks (Konfiguration dokumentiert in `CONTRIBUTING.md`)

### 12.3 README-Badges

Root-README und jede Paket-README tragen einheitliche Badges: CI-Status, Codecov-Abdeckung, PHPStan-Level,
Packagist-Version, Downloads, unterstützte PHP-Versionen, Lizenz. Die TYPO3-Extension zusätzlich TER-Version und
TYPO3-Kompatibilität, das WordPress-Plugin zusätzlich wordpress.org-Version und getestete WordPress-Version.

### 12.4 Dokumentation

| Paket | Format | Ort |
|---|---|---|
| Kernbibliotheken | Markdown | `docs/` im Monorepo, gerendert als Projekt-Website (GitHub Pages) |
| TYPO3 | reStructuredText (TYPO3-Dokumentationsstandard) | `Documentation/`, docs.typo3.org |
| Symfony | RST (Symfony-Dokumentationsstandard) | `docs/` im Bundle |
| WordPress | `readme.txt` + Markdown | wordpress.org-Plugin-Seite und `docs/` |

Zusätzlich im Monorepo: `CONTRIBUTING.md`, `SECURITY.md` (Meldung über GitHub Private Vulnerability Reporting),
`CODE_OF_CONDUCT.md`, Issue- und PR-Templates.

## 13. Beispiel (`examples/plain-php`)

Ein lauffähiges Beispiel ohne Framework: `docker compose up` startet einen vorkonfigurierten `node-oidc-provider` und
`php -S`. Gezeigt werden Login, Callback, UserInfo, Refresh, RP-Initiated Logout und Back-Channel-Logout in weniger als
200 Zeilen, aufgebaut mit `nyholm/psr7` und `symfony/http-client`. Kern des Callback-Endpunkts:

```php
// public/callback.php
$request = $creator->fromGlobals();
$store   = new SessionTransactionStore($_SESSION);

try {
    $result = $rp->handleCallback($request, $store);
    $_SESSION['user'] = [
        'sub'     => $result->idToken->subject(),
        'name'    => $result->claims->get('name'),
        'binding' => $result->sessionBinding->toArray(),
    ];
    $_SESSION['tokens'] = $result->tokens->toArray();
    redirect('/');
} catch (StepUpRequiredException $e) {
    redirect('/login?' . http_build_query($e->requirements()->toQuery()));
} catch (OAuthException $e) {
    $logger->warning('Login failed', $e->context());
    render('error', ['message' => $e->publicMessage()]);
}
```

## 14. Entscheidungen

| Thema | Entscheidung |
|---|---|
| Projektname | Beschreibende Namen: Monorepo `sritterkh/php-openid`, Split-Repos `sritterkh/php-openid-<paket>`, Composer-Vendor `sritterkh`, Namespace `Sritterkh\`; TYPO3-Extension `oidcauthentication` |
| Lizenz | MIT |
| PHP | ≥ 8.4 (aktuelle Sprach- und ext-openssl-Funktionen wie Ed25519) |
| Repository | Monorepo mit Subtree-Split in schreibgeschützte Repos je Paket |
| JOSE | Eigene Interfaces (`sritterkh/jose`), Standard-Adapter auf web-token/jwt-framework |
| Zusätzliche Spezifikationen | RFC 7636, 9449, 9101, 9207, 8705 (als Modul) |
| JARM / FAPI 2.0 Message Signing | Vorerst nicht |
| Resource-Server-Komponenten | Nicht im Umfang, Fokus auf Benutzer-Authentifizierung als Client |
| RFC 8707, RFC 7592 | Vorerst nicht |
| Framework-Versionen | Symfony 6.4 LTS / 7.x, TYPO3 13 LTS / 14, WordPress 6.x |
| TYPO3: Konfiguration | Datensätze mit Backend-Modul plus nur lesbare Provider „as code“ (YAML), Site Set fürs Frontend |
| TYPO3: Benutzer | Provisioning pro Provider (`create`/`link`/`create_and_link`), Zuordnung über Issuer + Subject, optional verifizierte E-Mail |
| TYPO3: Backend-Login | Provider-Buttons neben dem Passwort-Login; Passwort-Login global oder pro Gruppe abschaltbar |
| Integrations-Priorität | TYPO3, dann Symfony, dann WordPress |
| Qualitätsanspruch Integrationen | Aushängeschild: Framework-konformer Aufbau, native Konfiguration und Dokumentation, ≥ 90 % Abdeckung, E2E-Tests |
| Repository-Standards | Jedes Paket mit README inkl. Badges, Changelog, Lizenz, eigenständig lauffähigen Tests; CI nach Abschnitt 12 |
