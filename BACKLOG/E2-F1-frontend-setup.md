---
id: E2-F1
titel: Aufbau Frontend-Stack (Variante A)
epic: E2
status: promptready
voraussetzungen:
  - E1-F1
---

# E2-F1: Aufbau Frontend-Stack (Variante A)

## User Story
Als Entwickler will ich alle Frontend-Komponenten installiert und grundkonfiguriert, ohne fachliche Inhalte. Nutzen: Login-, Produkt- und Warenkorb-Seiten in eigenen Stories direkt darauf aufbauen.

## Aufgaben

### 0. Kompatibilität prüfen (vor Installation)
- [ ] Kompatibilität mit Symfony 8.1 / PHP 8.5 prüfen: `symfony/twig-bundle`, `symfony/form`, `symfony/asset-mapper`, `symfony/stimulus-bundle`, `symfony/ux-turbo`
- [ ] Abhängigkeiten prüfen (`composer require --dry-run` bzw. `composer why`): neue transitive Symfony-Komponenten auflisten und melden
- [ ] Inkompatibilität → stoppen, Rückfrage

### 1. Installation
- [ ] `symfony/twig-bundle` installieren
- [ ] `symfony/form` installieren
- [ ] `symfony/asset-mapper` installieren
- [ ] `symfony/stimulus-bundle` installieren
- [ ] `symfony/ux-turbo` installieren
- [ ] Bootstrap (CSS + JS) per `importmap:require` einbinden, ohne Node
- [ ] `symfony/translation` nicht installieren, nicht nutzen

### 2. Grundkonfiguration
- [ ] Flex-Rezepte für Twig, Form, AssetMapper, Stimulus, Turbo angewendet
- [ ] `importmap.php` enthält Bootstrap, `@hotwired/stimulus`, `@hotwired/turbo`
- [ ] `assets/app.js` lädt Bootstrap-CSS, Bootstrap-JS, Stimulus
- [ ] Basis-Layout `templates/base.html.twig`: Bootstrap eingebunden, `importmap('app')`, Blöcke `title`, `body`
- [ ] Platzhalter-Startseite `/` (Twig, erbt `base.html.twig`); nur technischer Nachweis, kein Inhalt
- [ ] Texte nur Deutsch, direkt in Twig; keine Übersetzungsdateien, kein `|trans`
- [ ] CSRF-Schutz für Formulare aktiv (`framework.csrf_protection`)
- [ ] Kein `package.json`, kein `node_modules`, kein Build-Schritt

### 3. Security / Firewalls
- [ ] Firewall `api` (`^/api`) unverändert: stateless, JWT, Provider `jwt`
- [ ] Firewall `main` als Grundgerüst: alles außerhalb `/api`, nach `api` definiert, `lazy: true`, Session-basiert
- [ ] Vorläufiger Provider für `main`: leerer `memory`-Provider; in `security.yaml` per Kommentar als vorläufig markieren (wird durch Customer-Provider ersetzt)
- [ ] `main` ohne Login-Logik: kein `form_login`, kein `logout`, kein `remember_me`
- [ ] Keine `access_control`-Regeln für fachliche Bereiche (z. B. `/warenkorb`)

### 4. Swagger-UI
- [ ] Route `/api/doc`: Swagger-UI (HTML), Controller `nelmio_api_doc.controller.swagger_ui`
- [ ] Route `/api/doc.json`: OpenAPI-JSON, Controller `nelmio_api_doc.controller.swagger`
- [ ] Beide öffentlich ohne JWT: `access_control` in `security.yaml` für `/api/doc` und `/api/doc.json` auf `PUBLIC_ACCESS`
- [ ] Kommentar in `config/routes/nelmio_api_doc.yaml` anpassen (Swagger-UI HTML unter `/api/doc`, JSON unter `/api/doc.json`)
- [ ] Swagger-UI-Assets ausgeliefert (z. B. `assets:install`), falls vom Bundle benötigt

### 5. Tests
- [ ] Funktionaler Test (`WebTestCase`): `GET /` ohne Login liefert HTTP `200`
- [ ] Funktionaler Test: Antwort von `/` enthält Importmap mit Bootstrap, `@hotwired/stimulus`, `@hotwired/turbo`
- [ ] Funktionaler Test: `GET /api/doc` ohne JWT → HTTP `200`, `Content-Type` `text/html`
- [ ] Funktionaler Test: `GET /api/doc.json` ohne JWT → HTTP `200`, JSON mit Schlüssel `openapi` und Pfad `/api/v1/health`
- [ ] Bestehenden Test `tests/Functional/Api/ApiAccessTest.php` (`/api/doc` erwartet JSON) auf `/api/doc.json` umstellen
- [ ] Bestehender Test: `/api/*` setzt kein Session-Cookie, weiter grün
- [ ] Übrige Tests aus E1-F1 (Health) weiter grün

## Akzeptanzkriterien
- Schritt 0 dokumentiert: Kompatibilität bestätigt, neue transitive Symfony-Komponenten gemeldet.
- `composer show` listet `symfony/twig-bundle`, `symfony/form`, `symfony/asset-mapper`, `symfony/stimulus-bundle`, `symfony/ux-turbo`.
- `composer.json` `require` enthält kein `symfony/translation`.
- `GET /` ohne Login: HTTP `200`, HTML rendert `base.html.twig`.
- HTML von `/` enthält `<script type="importmap">` mit Einträgen Bootstrap, `@hotwired/stimulus`, `@hotwired/turbo`.
- `bin/console debug:asset-map` listet `app.js` und Bootstrap-CSS.
- Kein `package.json`, kein `node_modules` im Projekt.
- Kein Verzeichnis `translations/` mit eigenen Übersetzungen; Templates ohne `|trans`.
- `bin/console debug:config framework csrf_protection`: aktiviert.
- `bin/console debug:firewall` zeigt `api` und `main`.
- Firewall `api` unverändert: stateless, JWT.
- Firewall `main`: `lazy`, vorläufiger `memory`-Provider, kein `form_login`, kein `logout`, kein `remember_me`.
- `GET /api/*` setzt kein Session-Cookie.
- `GET /api/doc` ohne JWT: HTTP `200`, HTML (Swagger-UI).
- `GET /api/doc.json` ohne JWT: HTTP `200`, OpenAPI-JSON mit `/api/v1/health`.
- `GET /api/v1/health` verhält sich wie in E1-F1.
- `bin/console lint:container` und `bin/console lint:twig templates/` fehlerfrei.
- `composer test`, `composer stan`, `composer cs` im Container: grün.

## Entscheidungen
- CSS-Framework? → Bootstrap
- Umfang E2-F1? → nur Installation + Grundkonfiguration, keine fachlichen Inhalte (Login, Customer, Seiten)
- Mehrsprachigkeit? → A: nur Deutsch, Texte direkt in Twig; `symfony/translation` nicht installieren
- Swagger-UI? → A: ja, HTML unter `/api/doc`, JSON unter `/api/doc.json`, beide öffentlich ohne JWT
- Firewall `main` in E2-F1? → ja, nur Grundgerüst (`lazy`, Session, vorläufiger leerer `memory`-Provider), ohne Login-Logik
- Admin / EasyAdmin? → entfällt projektweit (User-Vorgabe); kein Admin, kein EasyAdmin, kein `/admin`

## Später (eigene Stories)
Aus E2-F1 ausgelagert. Bereits getroffene Entscheidungen gelten weiter.

**Security / Login**
- Firewall `main` erweitern: `form_login`, `logout`
- Vorläufigen `memory`-Provider durch Customer-Provider (Entity `Customer`) ersetzen
- Keine Rollen: kein `ROLE_*`, keine `role_hierarchy`; Zugriff = als Customer angemeldet; objektbezogene Rechte per Voter
- `remember_me` („Angemeldet bleiben“) – Entscheidung: ja
- CSRF-Schutz Login-Formular
- Login-Throttling über Rate Limiter (gilt für Web- und API-Login)
- Throttling Web-Login wie API: 5 Versuche / 15 min je E-Mail + IP
- Seiten Login, Logout, Registrierung; Registrierung nutzt denselben Application-Service wie die API
- Zugriff: `/warenkorb` nur angemeldeter Customer (`IS_AUTHENTICATED_FULLY`)
- Test: `/api` mit Web-Session-Cookie, ohne JWT → HTTP `401`
- Tests: Login ok, falsches Passwort, Logout, Zugriffsschutz, `remember_me`, Login ohne CSRF-Token abgelehnt, Drosselung nach Fehlversuchen
- Voraussetzung: Customer-Entity, Registrierung, Login aus Epic 1 (`E1-F2-customer`)
- Offen: Remember-Me-Dauer (Optionen: 7 Tage Symfony-Standard / 30 Tage / anderer Wert)

**Layout / Seiten**
- Seiten und URLs auf Deutsch (`/warenkorb`) – Entscheidung: Deutsch
- Navigation, Login-Status, Name im Header, Warenkorb-Badge, Flash-Messages im Basis-Layout
- Startseite / Produktliste (öffentlich), ersetzt Platzhalter-Startseite
- Warenkorb-Seite `/warenkorb`
- Bestätigungsseiten aus E1-F2: `/registrierung/bestaetigen` (Registrierung und E-Mail-Änderung), `/passwort-zuruecksetzen`
- Fehlerseiten 403, 404, 500
- Offen: Name im Header – welches Feld (Optionen: E-Mail / Vorname + Nachname / Anzeigename); hängt an roadmap Frage 2
- Offen: Inhalt Produktliste / Warenkorb-Badge vor Meilenstein 3, 4 (Optionen: Platzhalter, Badge fest `0` / erst nach Produktkatalog und Warenkorb)

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

## Developer-Prompt
```text
ZIEL
Frontend-Stack (Variante A: Twig, Form, AssetMapper, Stimulus, Turbo, Bootstrap) installieren und grundkonfigurieren. Dazu Firewall `main` als Grundgerüst und Swagger-UI unter /api/doc. Keine fachlichen Inhalte.

KONTEXT
- Backlog: BACKLOG/E2-F1-frontend-setup.md (nur lesen). Voraussetzung E1-F1 (Backend-Setup) ist umgesetzt.
- Tech-Stack: CLAUDE.md. Symfony 8.1, PHP 8.5, Docker/Compose. Alle Befehle im Container.
- Relevante Dateien: config/packages/security.yaml, config/routes/nelmio_api_doc.yaml, tests/Functional/Api/ApiAccessTest.php, importmap.php, assets/app.js, templates/base.html.twig.
- Firewall `api` (^/api, stateless, JWT, Provider `jwt`) existiert und bleibt unverändert.
- access_control enthält aktuell `^/api/doc$` als PUBLIC_ACCESS; `/api/doc` liefert aktuell JSON.
- Projekt ohne Admin und ohne Rollen: kein Admin-Bereich, kein EasyAdmin, keine Route /admin.

AUFGABEN
0. Kompatibilität prüfen, VOR Installation:
   - symfony/twig-bundle, symfony/form, symfony/asset-mapper, symfony/stimulus-bundle, symfony/ux-turbo mit Symfony 8.1 / PHP 8.5 kompatibel? (`composer require --dry-run ...`)
   - Neue transitive Symfony-Komponenten auflisten und melden (z. B. symfony/asset, symfony/ux-twig-component).
   - Bei Inkompatibilität: STOPPEN und rückfragen. Nichts installieren.
1. Installieren: symfony/twig-bundle, symfony/form, symfony/asset-mapper, symfony/stimulus-bundle, symfony/ux-turbo. Flex-Rezepte anwenden.
2. Bootstrap (CSS + JS) per `bin/console importmap:require` einbinden. Kein Node, kein package.json, kein node_modules, kein Build-Schritt.
3. importmap.php: Bootstrap, @hotwired/stimulus, @hotwired/turbo. assets/app.js lädt Bootstrap-CSS, Bootstrap-JS, Stimulus.
4. templates/base.html.twig: Bootstrap eingebunden, `importmap('app')`, Blöcke `title`, `body`.
5. Platzhalter-Startseite `/`: Controller + Twig-Template, erbt base.html.twig, nur technischer Nachweis.
6. CSRF-Schutz für Formulare aktiv (framework.csrf_protection).
7. Texte nur Deutsch direkt in Twig. symfony/translation nicht installieren, nicht nutzen; kein `|trans`, keine eigenen Übersetzungsdateien.
8. security.yaml:
   - Firewall `api` unverändert.
   - Neue Firewall `main` nach `api`: alles außerhalb /api, `lazy: true`, Session-basiert.
   - Provider für `main`: leerer `memory`-Provider, per Kommentar als vorläufig markieren (wird durch Customer-Provider ersetzt).
   - Kein form_login, kein logout, kein remember_me.
   - Keine access_control-Regeln für fachliche Bereiche.
   - access_control: /api/doc und /api/doc.json PUBLIC_ACCESS (vor der ^/api-Regel).
9. Swagger-UI:
   - config/routes/nelmio_api_doc.yaml: `/api/doc` → nelmio_api_doc.controller.swagger_ui (HTML); `/api/doc.json` → nelmio_api_doc.controller.swagger (JSON).
   - Kommentar in der Datei anpassen.
   - Swagger-UI-Assets ausliefern (z. B. assets:install), falls vom Bundle benötigt.
10. Tests (WebTestCase):
    - GET / ohne Login → 200.
    - HTML von / enthält <script type="importmap"> mit Bootstrap, @hotwired/stimulus, @hotwired/turbo.
    - GET /api/doc ohne JWT → 200, Content-Type text/html.
    - GET /api/doc.json ohne JWT → 200, JSON mit `openapi` und Pfad `/api/v1/health`.
    - tests/Functional/Api/ApiAccessTest.php: bestehenden JSON-Test von /api/doc auf /api/doc.json umstellen.
    - Bestehender Test: /api/* setzt kein Session-Cookie → weiter grün.

ENTSCHEIDUNGEN / VORGABEN
- CSS-Framework: Bootstrap.
- Kein Admin, kein EasyAdmin, keine Rollen.
- Nur Deutsch, Texte direkt in Twig; symfony/translation nicht installieren.
- Swagger-UI: HTML /api/doc, JSON /api/doc.json, beide öffentlich ohne JWT.
- Firewall main: nur Grundgerüst, vorläufiger leerer memory-Provider, ohne Login-Logik.
- Umfang: nur Installation + Grundkonfiguration, keine fachlichen Inhalte (Login, Customer, Seiten).

AKZEPTANZKRITERIEN
- Schritt 0 dokumentiert: Kompatibilität bestätigt, neue transitive Symfony-Komponenten gemeldet.
- composer show listet symfony/twig-bundle, symfony/form, symfony/asset-mapper, symfony/stimulus-bundle, symfony/ux-turbo.
- composer.json require enthält kein symfony/translation.
- GET / ohne Login: 200, HTML rendert base.html.twig.
- HTML von / enthält <script type="importmap"> mit Bootstrap, @hotwired/stimulus, @hotwired/turbo.
- bin/console debug:asset-map listet app.js und Bootstrap-CSS.
- Kein package.json, kein node_modules.
- Keine eigenen Übersetzungsdateien, Templates ohne |trans.
- bin/console debug:config framework csrf_protection: aktiviert.
- bin/console debug:firewall zeigt api und main.
- Firewall api unverändert (stateless, JWT). Firewall main: lazy, vorläufiger memory-Provider, kein form_login/logout/remember_me.
- GET /api/* setzt kein Session-Cookie.
- GET /api/doc ohne JWT: 200, HTML. GET /api/doc.json ohne JWT: 200, OpenAPI-JSON mit /api/v1/health.
- GET /api/v1/health verhält sich wie in E1-F1.
- bin/console lint:container und bin/console lint:twig templates/ fehlerfrei.

VORGEHEN
- TDD gemäß .claude/rules/TDD.md.
- Code-Style gemäß .claude/rules/code_style.md.
- Best Practices gemäß Skill `best-practice` (.claude/skills/best-practice/SKILL.md).
- Ablauf gemäß .claude/agents/orchestrierer.md (symfony_architect → php_unit → implementer → Review).

ABSCHLUSS
- composer test (PHPUnit), composer stan (PHPStan), composer cs (PHPCS PSR-12) im Container grün.

VERBOTE
- Keine Änderungen an BACKLOG/.
- Keine neuen Komponenten außerhalb des Tech-Stacks (CLAUDE.md) ohne Rückfrage. Ausnahme: Bootstrap (entschieden); transitive Abhängigkeiten nur nach Meldung in Schritt 0.
```
