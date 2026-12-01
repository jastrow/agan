---
id: E2-F5a
titel: Customer-Web-Auth (Registrierung, Login, Logout, Passwort vergessen)
epic: E2
status: mergerequest
voraussetzungen:
  - E1-F2
  - E1-F8
  - E2-F1
  - E2-F2
  - E2-F3
  - E2-F4
---

# E2-F5a: Customer-Web-Auth (Registrierung, Login, Logout, Passwort vergessen)

Teil 1 von 3 der aufgeteilten Story E2-F5. Folgen: `E2-F5b-customer-web-konto.md`, `E2-F5c-customer-web-warenkorb-bestellung.md`.

## User Story
Als Customer will ich mich im Web registrieren, E-Mail bestätigen, an- und abmelden und mein Passwort zurücksetzen. Nutzen: Kundenzugang ohne API-Client (Demo).

## Ist-Stand
- Web vorhanden: Shop, Gast-Warenkorb (Session), Gast-Bestellung (E2-F4), Admin-Login, Admin-Waren-CRUD.
- Firewall `main`: nur Gerüst (`lazy`, Provider `customer_by_email`), kein `form_login`.
- Login-Listener `WarenkorbUebernahmeBeimLogin` (E1-F8) hört auf `LoginSuccessEvent`, Firewall `main`; Flash `warenkorb_uebernahme_abgelehnt`.
- `config/routes/frontend_links.yaml`: Routen `web_email_verification`, `web_password_reset` ohne Controller (404).
- Customer-Felder: `firstName`, `lastName`, `salutation`, `email`.
- `App\Customer` nutzt `App\Api`-Typen (siehe Aufgabe 0).
- Dev-Demo: `login@agan.localhost`, `login2@agan.localhost`, Passwort `login1234!`; Mails in Mailpit `http://localhost:8025`.

## Aufgaben

### 0. Entkopplung `App\Customer` von `App\Api`
Gemeint: Application-Services in `App\Customer` nehmen heute API-Request-DTOs (`App\Api\V1\Request\*`) entgegen und werfen API-/HTTP-Exceptions (Problem Details, `TooManyRequestsHttpException`). Web-Controller würden dadurch von der API-Schicht abhängen. Ziel: Services kennen nur eigene Eingabeobjekte und Domänen-Exceptions; API- und Web-Controller mappen jeweils selbst (API → Problem Details, Web → Formularfehler/Flash).
- [ ] Eigene Eingabeobjekte in `App\Customer` für `CustomerRegistration`, `EmailVerificationConfirmer`, `ProfileUpdater` (statt `RegisterCustomerRequest`, `VerifyEmailRequest`, `UpdateProfileRequest`)
- [ ] Domänen-Exceptions statt `ProblemDetailsExceptionInterface` / `Violations` / `TooManyRequestsHttpException` in `EmailAlreadyTaken`, `EmailVerificationFailed`, `PasswordResetFailed`, `ProfileUpdater`
- [ ] DTO → Eingabeobjekt per `zuEingabe()` im Request-DTO (Muster `WareRequest`)
- [ ] Domänen-Exception → Problem Details zentral im vorhandenen API-Fehler-Listener über `CustomerProblemMapper` (Muster `WareGesperrt`); kein try/catch je API-Controller
- [ ] API-Verhalten und -Antworten unverändert
- [ ] `EmailVerificationConfirmer`: keine Abhängigkeit von API-Request-DTO (signierte URL aus Eingabeobjekt)
- [ ] Kein `use App\Api\…` mehr in `src/Customer`
- [ ] Bestehende API-Tests unverändert grün

### 1. Security (Firewall `main`)
- [ ] Firewall `main`: Provider `customer_by_id` (Identifier = UUID; nötig für remember_me/Session-Refresh); nur `form_login` nutzt `customer_by_email`
- [ ] `form_login` (Provider `customer_by_email`), CSRF aktiv (`enable_csrf`, `_csrf_token`, `csrf_token_id: authenticate`), Standard-Zielseite `/`, `target_path` (zuletzt aufgerufene Seite) wird genutzt
- [ ] `logout` (Pfad, CSRF, Ziel `/`)
- [ ] `remember_me`: 30 Tage, Cookie `secure: true` (dev/prod), `httponly`, `samesite=lax`; nur `when@test` `secure: auto` (Acceptance-Browser über `http://nginx:8088`); Checkbox „Angemeldet bleiben“
- [ ] Login-Throttling: 5 Versuche / 15 min je E-Mail + IP; in `when@test` eigener `cache_pool` wie Firewall `admin`
- [ ] Customer-Checker (unbestätigt / gelöscht) wie API prüfen und für `main` setzen (Fehler deutsch, ohne Account-Enumeration)
- [ ] Keine Rollen: kein `ROLE_*`, keine `role_hierarchy`; Zugriff = als Customer angemeldet; Objektrechte per Voter
- [ ] `access_control`: öffentlich bleiben Shop, Gast-Warenkorb, Gast-Bestellung, Registrierung, Login, Bestätigungsseiten, Passwort-vergessen-Seiten; Kundenbereich nur angemeldet → Redirect Login (Regel für `^/konto`; F5b/F5c ergänzen weitere Pfade)
- [ ] Firewalls `admin` und API unverändert

### 2. Registrierung und E-Mail-Bestätigung
- [ ] Seite Registrierung (Felder: E-Mail, Passwort, Anrede, Vorname, Nachname, Geburtstag), Service `CustomerRegistration`
- [ ] Seite `/registrierung/bestaetigen` (Ziel des Mail-Links, Route `web_email_verification`)
- [ ] Seite „Bestätigungsmail erneut senden“
- [ ] `config/routes/frontend_links.yaml` entfernen; Routen `web_email_verification`, `web_password_reset` per Controller-Attribut (gleiche Namen und Pfade)

### 3. Login / Logout / Passwort vergessen
- [ ] Login-Seite (E-Mail, Passwort, „Angemeldet bleiben“), deutsche Fehlermeldung bei falschem Passwort
- [ ] Logout (CSRF)
- [ ] Seite „Passwort vergessen“ (anfordern, Antwort immer gleich)
- [ ] Seite `/passwort-zuruecksetzen` (neues Passwort setzen, Ziel des Mail-Links)

### 4. Layout und Fehlerseiten
- [ ] Header: Gast → „Login“, „Registrieren“; angemeldet → Vorname + Nachname, Logout (Link „Mein Konto“ ergänzt F5b)
- [ ] Flash `warenkorb_uebernahme_abgelehnt` (Liste wareId + Grund) im Layout anzeigen
- [ ] Fehlerseiten 403, 404, 500 (Twig, Bootstrap)
- [ ] `/api`-Fehler bleiben `application/problem+json`

### 5. Formulare
- [ ] Eingebaute Meldungen (CSRF ungültig, `invalid_message`) deutsch (kein `symfony/translation`)
- [ ] Texte nur Deutsch direkt in Twig

### 6. Tests
- [ ] Unit/Integration: Services nach Entkopplung (Eingabeobjekte, Domänen-Exceptions)
- [ ] WebTestCase: Login ok, falsches Passwort, Logout, Redirect auf `target_path`, unbestätigter Account abgelehnt
- [ ] `remember_me`: Cookie gesetzt, Wiederanmeldung ohne Session
- [ ] Login ohne CSRF-Token abgelehnt
- [ ] Drosselung nach 5 Fehlversuchen
- [ ] `/api` mit Web-Session-Cookie ohne JWT → `401`
- [ ] Rate-Limit Web-Registrierung: `#[RateLimit]` auf jedem POST wie API; Test
- [ ] `remember_me`-Cookie: Eigenschaft `secure` per Test mit HTTPS geprüft
- [ ] Infra: `docker/nginx/acceptance.conf` setzt `MAILER_DSN smtp://mailer:1025` und `DEFAULT_URI http://nginx:8088` (Mailpit-Acceptance, nur dev)
- [ ] Registrierung → Mail (Mailer-Test) → Bestätigung → Login
- [ ] Bestätigungsmail erneut senden
- [ ] Passwort vergessen → Mail → neues Passwort → Login
- [ ] Login übernimmt Gast-Warenkorb; abgelehnte Waren → Flash sichtbar
- [ ] Fehlerseiten 403, 404
- [ ] Codeception-Acceptance (WebDriver): Registrierung → Bestätigung (Mailpit-Link) → Login, „Angemeldet bleiben“
- [ ] Bestehende Tests grün

## Akzeptanzkriterien
- `src/Customer` ohne `App\Api`-Abhängigkeit; API-Verhalten unverändert (bestehende Tests grün).
- Registrierung im Web, E-Mail bestätigen (Link aus Mailpit), Mail erneut senden.
- Login/Logout per Formular mit CSRF; ohne gültiges Token abgelehnt.
- „Angemeldet bleiben“ hält Login 30 Tage über Session-Ende (Cookie `secure` in dev/prod, `httponly`, `samesite=lax`).
- Web-Registrierung: Rate-Limit auf jedem POST wie API.
- Falsches Passwort: deutsche Fehlermeldung; nach 5 Fehlversuchen / 15 min je E-Mail + IP gedrosselt.
- Nach Login: Redirect auf zuletzt aufgerufene Seite, sonst `/`.
- Passwort vergessen + Reset über Mail-Link funktioniert.
- Login übernimmt Gast-Warenkorb; abgelehnte Waren als Flash sichtbar.
- Header zeigt je Zustand Gast- bzw. Customer-Links; Name = Vorname + Nachname.
- Fehlerseiten 403, 404, 500 als HTML; `/api`-Fehler weiter `application/problem+json`.
- `/api` mit Web-Session-Cookie ohne JWT → `401`.
- `frontend_links.yaml` entfernt; Mail-Links liefern kein 404.
- Keine Rollen, keine neue Komponente außerhalb Tech-Stack.
- `composer test`, `composer stan`, `composer cs`, `lint:container`, `lint:twig` grün.

## Entscheidungen
- Aufteilung → B: F5a Auth, F5b Konto, F5c Warenkorb/Bestellung (User: „machs in 3 (B)“)
- Keine Rollen → Zugriff = angemeldeter Customer, Voter für Objektrechte (E2-F1)
- Login-Throttling Web → wie API: 5 / 15 min je E-Mail + IP (E2-F1)
- `remember_me` → ja (E2-F1); Dauer 30 Tage, `secure`/`httponly`/`samesite=lax` → Empfehlung PO, vom User nicht beantwortet
- Registrierung → gleicher Application-Service wie API (E2-F1)
- Formularmeldungen → deutsch, ohne `symfony/translation` (E2-F1)
- Firewall `main` → Name fix, Login-Listener E1-F8 nutzt sie (E1-F8)
- E1-F3 Entkopplung → als Aufgabe 0 in E2-F5a (wie `WarePflege` bei E2-F2) → Empfehlung PO, vom User nicht beantwortet (Erklärung siehe Aufgabe 0)
- Mapping Domänen-Exception → Problem Details → zentral im API-Fehler-Listener via `CustomerProblemMapper` (Muster `WareGesperrt`); DTO → Eingabeobjekt per `zuEingabe()` (Muster `WareRequest`) (User, 2026-11-30)
- `remember_me`-Cookie `secure` → `true` in dev/prod, `auto` nur in `when@test`; Secure per HTTPS-Test geprüft (User, 2026-11-30)
- Firewall `main` Provider → `customer_by_id`; `form_login` → `customer_by_email` (technisch notwendig, User, 2026-11-30)
- Acceptance-Infra → `acceptance.conf` mit `MAILER_DSN smtp://mailer:1025`, `DEFAULT_URI http://nginx:8088` (User, 2026-11-30)
- Rate-Limit Web-Registrierung → `#[RateLimit]` auf jedem POST wie API → Empfehlung Architekt, vom User nicht beantwortet
- Name im Header → Vorname + Nachname (Felder `firstName`, `lastName` existieren in `Customer`) → Empfehlung PO, vom User nicht beantwortet
- Redirect nach Login → zuletzt aufgerufene Seite (`target_path`), sonst `/` → Empfehlung PO, vom User nicht beantwortet

## Offene Minor-Befunde aus Review (unerledigt)
Review 2026-11-30, Urteil: freigegeben. Minors unerledigt (User: „notiere die minors in der story und als unerledigt“).
- [ ] Sicherheit/Produkt: `RegistrierungController.php:58-59` vergebene E-Mail → Feldfehler „bereits vergeben“ (422) = E-Mail-Enumeration (wie API); Rate-Limit bremst. Als Entscheidung festhalten oder einheitliche Antwort + Hinweismail
- [ ] Sicherheit: `config/packages/security.yaml` `^/konto` nur `IS_AUTHENTICATED` (remember_me reicht). In F5b sensible Aktionen (Passwort/E-Mail ändern, Konto löschen) per `IS_AUTHENTICATED_FULLY` oder aktuellem Passwort schützen
- [x] Wartbarkeit: Regel „abgelehntes Formular → 422“ dreifach (`RegistrierungController.php:159-167`, `PasswortController.php:55-57,105-107`) – erledigt in E2-F5b: Trait `App\Controller\Web\FormularAntwort`
- [ ] Wartbarkeit: Literal `'email'` statt `EmailAlreadyTaken::FIELD` (`RegistrierungController.php:62`, noch offen)
- [x] Wartbarkeit: `src/Twig/LayoutFunktionen.php:67-80` Session-Guards aus `flashMeldungen()` kopiert; private `flashBag()` extrahieren – erledigt in E2-F5c (private `flashBag()`)
- [x] UX: `templates/_warenkorb_ablehnungen.html.twig:7` nennt abgelehnte Ware nicht (Aufgabe: wareId + Grund); Warenname anzeigen – erledigt in E2-F5c (jetzt „Hersteller Modell Version“, Fallback „Eine Ware“)
- [ ] Test: 403/500 nur Template-Render (`FehlerseitenTemplateTest`), kein HTTP-Pfad (403 in F5b nachziehen)
- [ ] Test: `LoginTest::testLoginMitBestaetigtemCustomerLeitetAufStartseite` Assertion nur im Trait
- [ ] Test: Drosselungstests „erneut senden“/„Passwort vergessen“ ohne „keine weitere Mail“-Prüfung
- [ ] Test: Login-Throttling nur gleiche E-Mail/IP getestet
- [ ] Design: Anrede uneinheitlich (Auth-Seiten duzen, Shop/Fehlerseiten siezen); eine Anrede festlegen
- [ ] Design: `error500.html.twig` ohne Layout/Bootstrap
- [ ] Design: keine eigene 429-Seite
- [x] Design: `base.html.twig` Nav-Links rechts ohne `ul/li`, Name ohne aria-label (erledigt 2026-12-01 (Header-Anpassung))
- [ ] Design: Login-Links per `<br>`
- [ ] Test-Hinweis F5b: `/konto` per HTTP inkl. `target_path` nach Zugriffsverweigerung testen

Nits (kein Handlungsbedarf):
- `Anmeldeziel` statisch
- `RegistrierungController` bündelt 3 Aufgaben
- Constraint-Duplikat zu `RegisterCustomerRequest`
- Mailpit-Demo-Zugangsdaten in `tests/Acceptance.suite.yml`
- `/api`-Ziele in `Anmeldeziel` erlaubt

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

## Developer-Prompt
```text
ZIEL
Customer-Web-Auth: Entkopplung App\Customer von App\Api (Aufgabe 0), danach form_login/logout/remember_me auf Firewall `main`, Registrierung, Bestätigung, Passwort vergessen/Reset, Header, Fehlerseiten.

VORAB / RISIKEN
- Aufgabe 0 zuerst, rein refactoring: API-Antworten (Problem Details, 429 bei E-Mail-Änderungs-Limit) müssen identisch bleiben; bestehende API-Tests als Absicherung vorher grün.
- Exception-Mapping zentral im API-Fehler-Listener (`CustomerProblemMapper`), nicht per try/catch in Controllern.
- Firewall `main` heißt exakt `main` (WarenkorbUebernahmeBeimLogin::FIREWALL); Listener läuft bereits, nicht ändern.
- `main` braucht Customer-Checker (unbestätigt/gelöscht) analog `App\Security\CustomerChecker`; Orientierung an Firewall `admin` (Login, Throttling, test-cache_pool).
- Session-Cookie darf `/api` nicht authentifizieren (api-Firewalls stateless, kein Session-Zugriff).

VORGABEN
- Orientierung an Admin-Login (E2-F2) für Controller/Templates. Symfony-Standard bevorzugen.
- frontend_links.yaml löschen, Routen mit gleichen Namen/Pfaden per Attribut.

ABLAUF
Skill `feature-umsetzen`.
```
