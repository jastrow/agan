---
id: E2-F1
titel: Aufbau Frontend-Stack (Variante A)
epic: E2
status: finished
voraussetzungen:
  - E1-F1
  - E1-F2
  - E1-F8
---

# E2-F1: Aufbau Frontend-Stack (Variante A)

## User Story
Als Entwickler will ich alle Frontend-Komponenten installiert und grundkonfiguriert, ohne fachliche Seiten. Nutzen: Webseiten (E2-F2, E2-F3) direkt darauf aufbauen.

## Aufgaben

### 0. Kompatibilität prüfen (vor Installation)
- [ ] Kompatibilität mit Symfony 8.1 / PHP 8.5 prüfen: `symfony/twig-bundle`, `symfony/form`, `symfony/asset-mapper`, `symfony/stimulus-bundle`, `symfony/ux-turbo`
- [ ] Abhängigkeiten prüfen (`composer require --dry-run` bzw. `composer why`): neue transitive Symfony-Komponenten auflisten und melden
- [ ] Inkompatibilität → stoppen, Rückfrage
- Gemeldete transitive Pakete (Schritt 0):
  - `symfony/http-client` (+ `symfony/http-client-contracts`)
  - `composer/semver` (AssetMapper)
  - `symfony/polyfill-intl-icu` (Form)
  - `twig/twig`
  - `symfony/twig-bridge`

### 1. Installation
- [ ] `symfony/asset` (8.1.*) installieren (Voraussetzung Swagger-UI)
- [ ] `symfony/twig-bundle` installieren
- [ ] `symfony/form` installieren
- [ ] `symfony/asset-mapper` installieren
- [ ] `symfony/stimulus-bundle` installieren
- [ ] `symfony/ux-turbo` installieren
- [ ] Bootstrap 5 (CSS + JS) per `importmap:require` einbinden, ohne Node
- [ ] Kein jQuery, keine Bootstrap-Icons
- [ ] `symfony/translation` nicht installieren, nicht nutzen

### 2. Grundkonfiguration
- [ ] Flex-Rezepte für Twig, Form, AssetMapper, Stimulus, Turbo angewendet
- [ ] `importmap.php` enthält Bootstrap, `@hotwired/stimulus`, `@hotwired/turbo`
- [ ] `assets/app.js` lädt Bootstrap-CSS, Bootstrap-JS, Stimulus
- [ ] Basis-Layout `templates/base.html.twig`: Bootstrap eingebunden, `importmap('app')`, Blöcke `title`, `body`
- [ ] Basis-Layout minimal: keine Navbar, keine Flash-Bereiche (kommen in E2-F2)
- [ ] Platzhalter-Startseite `/` (Twig, erbt `base.html.twig`); nur technischer Nachweis, wird in E2-F3 ersetzt
- [ ] Texte nur Deutsch, direkt in Twig; keine Übersetzungsdateien, kein `|trans`
- [ ] CSRF: Flex-Rezept-Standard Symfony 8 übernehmen (stateless CSRF: `config/packages/csrf.yaml`, `assets/controllers/csrf_protection_controller.js`)
- [ ] Kein `package.json`, kein `node_modules`, kein Build-Schritt
- [ ] `config/routes/frontend_links.yaml` (`web_email_verification`, `web_password_reset`) unverändert

### 3. Security / Firewalls
- [ ] Bestehende API-Firewalls unverändert: `dev`, `api_admin_login`, `api_admin`, `api_login`, `katalog`, `api`
- [ ] Firewall `main` als letzte Firewall: ohne `pattern` (fängt alles außerhalb `/api` und `dev`), `lazy: true`, Session-basiert
- [ ] `dev`-Firewall (inkl. `assets`) unverändert: AssetMapper-Auslieferung `/assets/` ohne Security
- [ ] Hinweis: E2-F2 setzt Firewall `admin` (`^/admin`) vor `main`
- [ ] Name exakt `main` (`App\Warenkorb\WarenkorbUebernahmeBeimLogin::FIREWALL = 'main'`)
- [ ] Provider für `main`: vorhandener `customer_by_email` (E1-F2)
- [ ] `main` ohne Login-Logik: kein `form_login`, kein `logout`, kein `remember_me`
- [ ] Keine `access_control`-Regeln für fachliche Bereiche

### 4. Swagger-UI
- [ ] Route `/api/doc`: Swagger-UI (HTML), Controller `nelmio_api_doc.controller.swagger_ui`
- [ ] Route `/api/doc.json`: OpenAPI-JSON, Controller `nelmio_api_doc.controller.swagger`
- [ ] `access_control`: `^/api/doc(\.json)?$` → `PUBLIC_ACCESS`, vor der `^/api`-Regel
- [ ] `nelmio_api_doc.areas.path_patterns` (heute `^/api(?!/doc$)`) auf `^/api(?!/doc(\.json)?$)` anpassen: `/api/doc.json` nicht in der Spec
- [ ] `access_control` heute `^/api/doc$` → ersetzen durch `^/api/doc(\.json)?$`
- [ ] Kommentar in `config/routes/nelmio_api_doc.yaml` anpassen (Swagger-UI HTML unter `/api/doc`, JSON unter `/api/doc.json`)
- [ ] Swagger-UI-Assets ausgeliefert (z. B. `assets:install`), falls vom Bundle benötigt

### 5. Tests
- [ ] `WebTestCase`: `GET /` ohne Login → HTTP `200`
- [ ] `GET /`: Importmap enthält Bootstrap, `@hotwired/stimulus`, `@hotwired/turbo`
- [ ] `GET /api/doc` ohne JWT → HTTP `200`, `Content-Type` `text/html`
- [ ] `GET /api/doc.json` ohne JWT → HTTP `200`, JSON mit Schlüssel `openapi` und Pfad `/api/v1/health`; Pfad `/api/doc.json` nicht in der Spec
- [ ] `tests/Functional/Api/ApiAccessTest.php`: `/api/doc` an ZWEI Stellen (Test ca. Zeile 141, Helper `fetchOpenApiSpec()` ca. Zeile 575) auf `/api/doc.json` umstellen
- [ ] Regression: nach Twig-Installation liefern `/api`-Fehler (401 ohne JWT, 404 unbekannte Route) weiter `application/problem+json`
- [ ] `/api/*` setzt kein Session-Cookie, weiter grün
- [ ] Übrige bestehende Tests weiter grün

## Akzeptanzkriterien
- Schritt 0 dokumentiert: Kompatibilität bestätigt, neue transitive Symfony-Komponenten gemeldet.
- `composer show` listet `symfony/twig-bundle`, `symfony/form`, `symfony/asset-mapper`, `symfony/stimulus-bundle`, `symfony/ux-turbo`, zusätzlich `symfony/asset`.
- `composer.json` `require` enthält kein `symfony/translation`, kein jQuery-Paket.
- `GET /` ohne Login: HTTP `200`, HTML rendert `base.html.twig` (minimal, ohne Navbar/Flash).
- HTML von `/` enthält `<script type="importmap">` mit Einträgen Bootstrap, `@hotwired/stimulus`, `@hotwired/turbo`.
- `bin/console debug:asset-map` listet `app.js` und Bootstrap-CSS.
- Kein `package.json`, kein `node_modules` im Projekt.
- Kein Verzeichnis `translations/` mit eigenen Übersetzungen; Templates ohne `|trans`.
- CSRF-Konfiguration entspricht Flex-Standard (stateless CSRF, `csrf_protection_controller.js` vorhanden).
- `bin/console debug:firewall` zeigt alle API-Firewalls unverändert und `main` als letzte.
- `main`: `lazy`, Provider `customer_by_email`, kein `form_login`, kein `logout`, kein `remember_me`.
- `GET /api/*` setzt kein Session-Cookie.
- `/api`-Fehler (401, 404) weiter `application/problem+json`.
- `GET /api/doc` ohne JWT: HTTP `200`, HTML (Swagger-UI).
- `GET /api/doc.json` ohne JWT: HTTP `200`, OpenAPI-JSON mit `/api/v1/health`, ohne `/api/doc.json`.
- `config/routes/frontend_links.yaml` unverändert.
- `GET /api/v1/health` verhält sich wie in E1-F1.
- `bin/console lint:container` und `bin/console lint:twig templates/` fehlerfrei.
- `composer test`, `composer stan`, `composer cs` im Container: grün.

## Entscheidungen
- CSS-Framework? → Bootstrap 5
- jQuery? → nein; Bootstrap 5 braucht keins, Stimulus + Turbo (Tech-Stack) decken Interaktion ab, jQuery wäre neue Komponente
- Umfang E2-F1? → nur Installation + Grundkonfiguration, keine fachlichen Seiten
- Mehrsprachigkeit? → nur Deutsch, Texte direkt in Twig; `symfony/translation` nicht installieren
- Swagger-UI? → ja, HTML unter `/api/doc`, JSON unter `/api/doc.json`, beide öffentlich ohne JWT
- Firewall `main` in E2-F1? → ja, nur Grundgerüst (`lazy`, Session, Provider `customer_by_email`), ohne Login-Logik
- Admin / EasyAdmin? → kein EasyAdmin; Admin-Weboberfläche in E2-F2; Admin-API (E1-F4) unverändert
- CSRF? → Flex-Rezept-Standard Symfony 8 (stateless CSRF)
- Bootstrap-Icons? → nicht in E2-F1; nur wenn eine Story sie braucht
- Trennung Installation / Seitenbau? → E2-F1 nur Installation + Grundkonfiguration; Webseiten in E2-F2 (Layout, Admin) und E2-F3 (Shop, Warenkorb) (User)
- Navbar, Flash-Bereich, Firewall `admin` in E2-F1? → nein, gehören zu E2-F2
- Voraussetzungen? → E1-F1; E1-F2 (Provider `customer_by_email`); E1-F8 (Firewall-Name `main`)
- symfony/asset? → ja, Voraussetzung Swagger-UI: NelmioApiDocBundle entfernt Service `nelmio_api_doc.controller.swagger_ui` ohne `symfony/asset` (`/api/doc` → 500) (User 2026-11-29)
- Neue Komponenten? → keine außerhalb Tech-Stack ohne Rückfrage; Ausnahme Bootstrap (entschieden); transitive Abhängigkeiten nur nach Meldung in Schritt 0

## Später (eigene Stories)
Bereits getroffene Entscheidungen gelten weiter.

**Webseiten (Layout, Admin-Login + Waren-CRUD, Shop, Gast-Warenkorb, Tauschen)**
- Layout, Admin → `E2-F2-admin.md`
- Shop, Warenkorb → `E2-F3-shop.md`

**Customer-Web-Login (eigene Story)**
- Umsetzung und offene Punkte (u. a. `remember_me`-Dauer, Name im Header) → `E2-F5a-customer-web-auth.md`, `E2-F5b-customer-web-konto.md`, `E2-F5c-customer-web-warenkorb-bestellung.md`
- Firewall `main`: `form_login` für Customer, `logout`, `remember_me` („Angemeldet bleiben“, Entscheidung: ja; Dauer offen: 7 Tage Symfony-Standard / 30 Tage / anderer Wert)
- Keine Rollen: kein `ROLE_*`, keine `role_hierarchy`; Zugriff = als Customer angemeldet; objektbezogene Rechte per Voter
- Login-Throttling Web wie API: 5 Versuche / 15 min je E-Mail + IP
- Seiten Login, Logout, Registrierung; Registrierung nutzt denselben Application-Service wie die API
- Bestätigungsseiten aus E1-F2 (`/registrierung/bestaetigen`, `/passwort-zuruecksetzen`), ersetzen `frontend_links.yaml`
- Bestellseiten für Gast inkl. Gast-Rate-Limit je IP (E1-F9) → `E2-F4-bestellung-web.md`; Customer-Bestellseiten erst mit dieser Story
- Flash `warenkorb_uebernahme_abgelehnt` (E1-F8) anzeigen
- Fehlerseiten 403, 404, 500
- Name im Header: welches Feld (Optionen: E-Mail / Vorname + Nachname / Anzeigename)
- Tests: Login ok, falsches Passwort, Logout, Zugriffsschutz, `remember_me`, Login ohne CSRF-Token abgelehnt, Drosselung, `/api` mit Web-Session-Cookie ohne JWT → `401`
- Vorab: E1-F3 (Status Offen) Frage „Architektur-Entkopplung `App\Customer` von `App\Api`“ klären
- Formulare: eingebaute Meldungen (CSRF ungültig, `invalid_message`) sind ohne `symfony/translation` englisch → in Formularen deutsch setzen

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

## Developer-Prompt
```text
ZIEL
Frontend-Stack (Twig, Form, AssetMapper, Stimulus, Turbo, Bootstrap 5) installieren und grundkonfigurieren; Firewall `main` als Grundgerüst; Swagger-UI unter /api/doc. Keine fachlichen Seiten.

VORAB / RISIKEN
- Aufgabe 0 (Kompatibilität, transitive Komponenten melden) VOR jeder Installation; bei Inkompatibilität stoppen und rückfragen.
- /api/doc liefert aktuell JSON: ApiAccessTest.php an zwei Stellen umstellen; path_patterns in nelmio_api_doc anpassen.
- Firewall `main` heißt exakt `main` (Konstante in WarenkorbUebernahmeBeimLogin), kommt nach allen API-Firewalls, Provider customer_by_email.

VORGABEN
- Kein Node, kein package.json, kein jQuery, kein symfony/translation.
- Kein EasyAdmin, keine Rollen. frontend_links.yaml unverändert.
- Flex-Standard für CSRF übernehmen.

ABLAUF
Skill `feature-umsetzen`.
```
