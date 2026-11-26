---
id: E1-F4
titel: Admin – eigene Benutzergruppe zur Warenpflege
epic: E1
status: mergerequest
voraussetzungen:
  - E1-F2
---

# E1-F4: Admin – eigene Benutzergruppe zur Warenpflege

## User Story
Als Betreiber will ich einen einzelnen Admin-Zugang (eigene Benutzergruppe, unabhängig von Customer) mit JWT-Login, den die API erkennt. Nutzen: Pflege-API (E1-F5) nur durch berechtigte Personen; mehrere Personen können über denselben Zugang parallel arbeiten.

## Aufgaben

### 1. Umfang
- [ ] Genau ein Admin-Konto, keine Tabelle, keine Entity, kein Repository, keine Migration
- [ ] Keine Rollen, keine Rollenhierarchie, keine Voter; Trennung nur über Firewalls und User-Provider
- [ ] Kein Admin-Anlegen, keine Registrierung, keine Passwort-Zurücksetzen-Funktion per API
- [ ] Mehrere Logins erzeugen mehrere parallel gültige JWT (stateless)

### 2. Konfiguration
- [ ] `security.yaml`: User-Provider `admin` vom Typ `memory` mit genau einem User
- [ ] Benutzername aus Env `ADMIN_USERNAME`
- [ ] Passwort-Hash aus Env `ADMIN_PASSWORD_HASH` (Erzeugung: `bin/console security:hash-password`)
- [ ] Kein Klartext-Passwort in Repo, Config oder Logs
- [ ] `.env`: nur Platzhalter + Kommentar zur Hash-Erzeugung; echte Werte in `.env.local` / Server-Env
- [ ] `.env.test`: fester Test-Hash für Tests (Test-Passwort im Test bekannt)
- [ ] Password-Hasher für den Admin-User (`PasswordAuthenticatedUserInterface`, Symfony-Standard)
- [ ] Passwortwechsel = Env ändern + Neustart/Cache neu; bestehende JWT laufen bis Ablauf weiter (Hinweis in Doku)
- [ ] Hinweis in README/Doku: `$` im Hash in `.env`-Dateien escapen (`\$`)

### 3. Firewalls (Reihenfolge: spezifisch vor allgemein)
- [ ] Firewall Login: `POST /api/v1/admin/login`, stateless, `json_login`, Felder `username` / `password`, Provider `admin`, Lexik-Success-Handler (Token-Antwort wie Customer-Login)
- [ ] Firewall `^/api/v1/admin`: stateless, Authenticator `jwt`, Provider `admin`
- [ ] Unauthenticated / ungültiges Token → 401 Problem Details wie E1-F2
- [ ] Customer-JWT auf `/api/v1/admin/*` → 401 (Customer-UUID dem Provider `admin` unbekannt)
- [ ] Admin-JWT auf Customer-Routen (z. B. `GET /api/v1/me`) → 401
- [ ] Bestehende Customer-Firewalls und Customer-Tests unverändert lauffähig

### 4. Token, Refresh, Logout
- [ ] Access-Token 15 min (wie Customer)
- [ ] Refresh: `POST /api/v1/admin/token/refresh` (gesdinet), Refresh-Rotation wie Customer
- [ ] Logout: `POST /api/v1/admin/logout` analog E1-F2 (Refresh-Token ungültig machen)
- [ ] Refresh-Token des Admin darf nicht an Customer-Refresh-Route nutzbar sein und umgekehrt
- [ ] Falls memory-Provider mit gesdinet nicht sauber machbar: Entscheidung `symfony_architect` mit Begründung (Fallback: nur Access-Token + Neu-Login), in Entscheidungen dokumentieren

### 5. Login-Schutz
- [ ] Rate Limiter wie Customer-Login: 5 Versuche / 15 min je Username + IP
- [ ] Überschreitung → 429 Problem Details
- [ ] Falsche Zugangsdaten → 401, einheitliche Meldung (kein Hinweis, ob Username oder Passwort falsch)

### 6. Nachweis-Endpoint
- [ ] `GET /api/v1/admin/me` → 200, Body `{ "username": "<ADMIN_USERNAME>" }`; dient als Beleg der Erkennung und für Tests
- [ ] Kein weiterer Inhalt (keine Hash-Ausgabe)

### 7. Doku
- [ ] OpenAPI (`nelmio/api-doc-bundle`): Admin-Routen in eigener Gruppe „Admin“ (Login, Refresh, Logout, me), Bearer-Auth, Fehlerantworten 401/429
- [ ] Nachteile dokumentieren (README/Doku): geteiltes Konto, keine Zuordnung, wer was geändert hat; Passwortwechsel nur per Env

### 8. Tests
- [ ] Funktionstests (PHPUnit): Login Erfolg / falsches Passwort / unbekannter User / Throttling
- [ ] Zwei Logins hintereinander → zwei verschiedene, beide gültige JWT
- [ ] `GET /api/v1/admin/me`: ohne Token 401, mit Admin-JWT 200, mit Customer-JWT 401
- [ ] `GET /api/v1/me` mit Admin-JWT → 401
- [ ] Refresh und Logout laut Abschnitt 4

## Akzeptanzkriterien
- `POST /api/v1/admin/login` mit korrekten Zugangsdaten aus Env → 200 + JWT (+ Refresh-Token)
- Falsche Zugangsdaten → 401 Problem Details, Meldung identisch für falschen Username und falsches Passwort
- 6. Fehlversuch innerhalb 15 min (gleicher Username + IP) → 429
- Zwei Logins liefern zwei verschiedene JWT, beide parallel gültig
- `GET /api/v1/admin/me`: Admin-JWT → 200 mit `username`; ohne Token → 401; Customer-JWT → 401
- Admin-JWT auf `GET /api/v1/me` → 401
- Refresh-Token Admin an Customer-Refresh-Route → abgelehnt; umgekehrt ebenso
- Access-Token läuft nach 15 min ab
- Logout macht Refresh-Token ungültig (oder dokumentierter Fallback aus Abschnitt 4)
- Kein Klartext-Passwort und kein echter Hash im Repo; `.env` enthält nur Platzhalter
- Keine neue Tabelle, keine Migration, keine Rollen
- OpenAPI enthält Admin-Routen
- Bestehende Customer-Tests grün
- PHPUnit, PHPStan (Level 8), PHPCS (PSR-12) grün

## Entscheidungen
- Admin = eigene Gruppe, unabhängig von Customer; keine Rolle am Customer, keine Rollenhierarchie → User-Vorgabe
- Admin pflegt Waren per API (Pflege-API in E1-F5) → User-Vorgabe
- Einfachste Variante: ein einzelner Admin-Login mit JWT, mehrere parallel gültige JWT → User-Vorgabe
- Umsetzung ohne Tabelle: Symfony-`memory`-Provider, `ADMIN_USERNAME` + `ADMIN_PASSWORD_HASH` aus Env → User-Entscheidung (Variante A)
- Trennung Admin/Customer über Firewalls und Provider, nicht über Rollen → Customer-JWT auf Admin-Routen und umgekehrt: 401 (nicht 403; 403 würde Rollen/Voter voraussetzen)
- PO-Entscheidung: Pfade `/api/v1/admin/login`, `/api/v1/admin/token/refresh`, `/api/v1/admin/logout`, `/api/v1/admin/me`
- PO-Entscheidung: `GET /api/v1/admin/me` als Nachweis-Endpoint (Antwort nur `username`)
- PO-Entscheidung: Access 15 min, Refresh + Logout wie Customer; Fallback bei technischer Unmöglichkeit durch `symfony_architect`
- PO-Entscheidung: Login-Throttling 5 / 15 min je Username + IP, einheitliche Fehlermeldung
- PO-Entscheidung: kein Anlegen/Ändern des Admins per API; Passwortwechsel nur per Env
- Bekannter Nachteil: geteiltes Konto, keine Zuordnung, wer was geändert hat → akzeptiert

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

keine

## Developer-Prompt
```text
Ziel: Einzelner Admin-Zugang (memory-Provider, Env-Credentials) mit JWT-Login, Refresh, Logout und `GET /api/v1/admin/me` laut Datei.

Vorgaben:
- Zwei Firewalls (Login `json_login`, Bereich `^/api/v1/admin` mit `jwt`), beide stateless, Provider `admin`; vor den Customer-Firewalls einordnen. Keine Rollen, keine Voter, keine Entity/Migration.
- Admin-Refresh-Token und Customer-Refresh-Token strikt trennen (gesdinet-Konfiguration, ggf. zweite Konfiguration/Provider-Bindung). Geht das mit memory-Provider nicht sauber: `symfony_architect` entscheidet, Fallback dokumentieren.
- Fehler als Problem Details wie E1-F2; Rate Limiter wie Customer-Login.
- Secrets: nur Platzhalter in `.env`, Test-Hash in `.env.test`; Hash-Escaping (`\$`) beachten.

Ablauf: Skill `feature-umsetzen`.
```
