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
- [ ] Beide öffentlich ohne JWT: `access_control` in `security.yaml` für `/api/doc` und `/api/doc.json` auf `PUBLIC_ACCESS`, vor der `^/api`-Regel (bisher nur `^/api/doc$`; `/api/doc` liefert bisher JSON)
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
- Neue Komponenten? → keine außerhalb Tech-Stack ohne Rückfrage; Ausnahme Bootstrap (entschieden); transitive Abhängigkeiten nur nach Meldung in Schritt 0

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
Frontend-Stack (Twig, Form, AssetMapper, Stimulus, Turbo, Bootstrap) installieren und grundkonfigurieren; Firewall `main` als Grundgerüst; Swagger-UI unter /api/doc. Keine fachlichen Inhalte.

VORAB / RISIKEN
- Aufgabe 0 (Kompatibilität, transitive Komponenten melden) VOR jeder Installation; bei Inkompatibilität stoppen und rückfragen.
- /api/doc liefert aktuell JSON, access_control kennt nur ^/api/doc$: bestehenden Test in ApiAccessTest.php umstellen.
- Firewall `api` bleibt unverändert; `main` kommt danach.

VORGABEN
- Kein Node, kein package.json, kein Build-Schritt; kein symfony/translation.
- Kein Admin, kein EasyAdmin, keine Rollen.

ABLAUF
Skill `feature-umsetzen`.
```
