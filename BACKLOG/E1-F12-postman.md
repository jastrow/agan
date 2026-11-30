---
id: E1-F12
titel: Postman-Collection für die REST-API (mit Demo-Zugängen)
epic: E1
status: mergerequest
voraussetzungen:
  - E1-F2
  - E1-F4
  - E1-F5b
  - E1-F6
  - E1-F7
  - E1-F8
  - E1-F9
  - E1-F11
---

# E1-F12: Postman-Collection für die REST-API (mit Demo-Zugängen)

## User Story
Als Entwickler / Tester will ich eine importierbare Postman-Collection mit Environment, die alle Funktionen der REST-API abdeckt, Tokens automatisch weitergibt und öffentlich dokumentierte Demo-Zugänge nutzt. Nutzen: API ohne Handarbeit testen und sich sofort anmelden können.

## Aufgaben
### 1. Collection und Environment
- [ ] Collection als JSON im Repo (Postman v2.1), importierbar: `postman/agan.postman_collection.json`
- [ ] Environment als JSON im Repo `postman/agan-local.postman_environment.json`: `baseUrl` (`http://localhost:8080`), Demo-Zugangsdaten, leere Token-Variablen
- [ ] Ordner je Bereich: Auth, Customer, Admin, Katalog, Waren-Pflege, Admin-Customer-Verwaltung, Warenkorb, Bestellung
- [ ] Jeder Endpunkt unter `/api/v1` als Request enthalten (Abgleich mit `/api/doc.json`)
- [ ] Ordner „Admin-Customer-Verwaltung“: vorerst leer, Beschreibung „folgt mit E1-F7“ (E1-F7 hat noch keine Routen)
- [ ] `GET /api/v1/health` im Ordner Katalog
- [ ] Beispiel-Body je Request, Variablen statt fester IDs (z. B. `{{wareId}}`)

### 2. Token-Weitergabe (JWT)
- [ ] Login-Request Customer (`POST /api/v1/auth/login`): Test-Script speichert `token` und `refreshToken` (Antwort-Key) in `customerToken` / `customerRefreshToken`
- [ ] Login-Request Admin (`POST /api/v1/admin/login`): Test-Script speichert in `adminToken` / `adminRefreshToken`
- [ ] Refresh-Requests (Customer, Admin) aktualisieren die Variablen
- [ ] Authorization Bearer auf Ordner-Ebene: `{{customerToken}}` bzw. `{{adminToken}}`
- [ ] Öffentliche Requests ohne Auth
- [ ] Test-Scripts je Request prüfen mindestens den Status-Code
- [ ] IDs aus Antworten (z. B. Ware, Bestellung) per Script in Variablen speichern

### 3. Demo-Zugänge (öffentlich im Git)
- [ ] Demo-Admin: bekannter Benutzername + Passwort, Hash dazu in `.env.dev` (nur dev, committet)
- [ ] 1–2 Demo-Customer: bekannte E-Mail + Passwort, bereits bestätigt; Anlage per Migration nur bei `APP_ENV=dev`
- [ ] Zugangsdaten stehen im Environment und im README
- [ ] Demo-Zugänge gelten nie in `prod` und nie in `test`
- [ ] README: Hinweis, dass `.env.dev.local` die Werte aus `.env.dev` überschreibt (Rangfolge: `.env` → `.env.local` → `.env.dev` → `.env.dev.local`; `.env.dev` überschreibt `.env.local`); eigener Admin nur per `.env.dev.local`

### 4. Abläufe mit Mail
- [ ] Requests für Registrierung, E-Mail-Bestätigung, Passwort-Reset enthalten
- [ ] Token aus der Mail (Mailpit, `http://localhost:8025`) manuell in Variable eintragen
- [ ] Beschreibung am Request nennt den manuellen Schritt

### 5. Abgleich-Test und Doku
- [ ] PHPUnit-Test: jede Route unter `/api/v1` kommt in der Collection vor
- [ ] README: Import, Environment wählen, Reihenfolge der Login-Requests

## Akzeptanzkriterien
- Collection und Environment importieren ohne Fehler in Postman
- Nach Login-Request sind Token-Variablen gesetzt und folgende Requests laufen ohne manuelles Kopieren
- Admin-Login und Customer-Login mit den Demo-Zugängen liefern 200 und ein JWT
- Jede Route unter `/api/v1` ist in der Collection vorhanden (Test grün)
- Refresh-Request liefert neues Token und überschreibt die Variable
- Demo-Zugänge existieren nur bei `APP_ENV=dev`
- Keine echten Geheimnisse in Collection/Environment (nur Demo-Werte)
- PHPUnit, PHPStan, PHPCS grün

## Entscheidungen
- Epic/Nummer → E1, E1-F12
- Alle Fragen → User: „machs nach deiner Empfehlung“. Folgende Entscheidungen per PO-Empfehlung:
- Demo-Admin: Wie anlegen? → A: Demo-Hash in `.env.dev`, committet, nur dev (Empfehlung)
- Demo-Customer: Wie anlegen? → A: Dev-only-Seed (Migration mit Prüfung `APP_ENV=dev`); C ausgeschlossen (bekannte Passwörter in prod) (Empfehlung)
- Ablage → `postman/agan.postman_collection.json` + `postman/agan-local.postman_environment.json` (Empfehlung)
- Abgleich-Test Routen vs. Collection → ja (Empfehlung)
- Mail-Abläufe → Token manuell aus Mailpit eintragen, Hinweis am Request (Empfehlung)
- Newman / CI → nein, nur Import in Postman (Empfehlung; neues Werkzeug)
- Env-Rangfolge (symfony/dotenv geprüft) → `.env` → `.env.local` → `.env.dev` → `.env.dev.local`; `.env.dev` überschreibt `.env.local`. User 2026-11-29: Demo-Admin aus `.env.dev` gilt lokal; eigener Admin nur per `.env.dev.local`
- Refresh-Token-Antwort-Key → `refreshToken`; Variablen `customerRefreshToken` / `adminRefreshToken` bleiben
- Ordner Admin-Customer-Verwaltung → leer mit Beschreibung „folgt mit E1-F7“; Abgleich-Test erzwingt Requests, sobald Routen existieren (Empfehlung Architekt)
- `GET /api/v1/health` → Ordner Katalog (Annahme)
- Demo-Werte → Admin `admin` / `Demo-Admin-2026!`; Customer `demo@agan.localhost`, `demo2@agan.localhost` / `Demo-Kunde-2026!`

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

keine

## Developer-Prompt
```text
Ziel: Postman-Collection + Environment + Demo-Zugänge (dev-only) gemäß Aufgaben/AK/Entscheidungen dieser Datei.

Vorab/Risiken:
- Admin-Hash in `.env.dev`: `$` im Bcrypt/Argon-Hash für Dotenv escapen (`\$`) bzw. in Single Quotes; Login real prüfen.
- Demo-Customer-Migration: Env-Prüfung `APP_ENV=dev` (Muster wie Demo-Warenmigration, nicht in test/prod). Passwort per Hasher erzeugen, Account bestätigt.
- Abgleich-Test: Routen aus Router (Präfix `/api/v1`) gegen Collection-JSON; keine Postman-Abhängigkeit zur Laufzeit.
- Kein Newman, keine neuen Pakete.

Reihenfolge: Demo-Zugänge → Collection/Environment → Abgleich-Test → README.
Ablauf: Skill `feature-umsetzen`.
```
