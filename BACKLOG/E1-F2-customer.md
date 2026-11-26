---
id: E1-F2
titel: Customer – Registrierung, Login, Kontoverwaltung, Profil (Backend)
epic: E1
status: mergerequest
voraussetzungen:
  - E1-F1
---

# E1-F2: Customer – Registrierung, Login, Kontoverwaltung, Profil (Backend)

## User Story
Als Besucher will ich mich als Customer registrieren, per E-Mail bestätigen, anmelden und mein Konto selbst verwalten (Profil, E-Mail ändern, Passwort ändern, Passwort zurücksetzen, Konto löschen). Nutzen: eigener, gesicherter Zugang zum Warenkorb-System.

## Aufgaben

### 1. Umfang
- [x] Nur Backend (Symfony), REST-API unter `/api/v1`, kein Frontend
- [x] Keine Zwei-Faktor-Authentifizierung
- [x] Einzige Benutzer-Entity: `Customer`

### 2. Security / Zugriff (ohne Rollen)
- [x] Keine Rollen: keine `ROLE_*`-Rollen, keine `role_hierarchy`
- [x] Firewall für `/api`: stateless, JWT, Entity-Provider `Customer`, Login-Feld E-Mail
- [x] `getRoles()` von `Customer` liefert keine fachliche Rolle (technische Umsetzung: `symfony_architect`)
- [x] Geschützte Routen: Zugriff = als Customer angemeldet (`IS_AUTHENTICATED_FULLY`)
- [x] Öffentliche Routen (Registrierung, Bestätigung, erneut senden, Login, Token erneuern, Reset): `PUBLIC_ACCESS`
- [x] `access_control` ohne `ROLE_*`-Regeln
- [x] Objektbezogene Rechte später per Voter (z. B. Warenkorb); in dieser Story nur eigene Daten über `/me`

### 3. Customer-Entity
- [x] Entity `Customer`, ID als UUID (`symfony/uid`)
- [x] Felder: E-Mail, Passwort-Hash, Anrede, Vorname, Nachname, Geburtstag (alle Pflicht)
- [x] Anrede als Enum, Werte: Herr, Frau, Divers
- [x] Vorname, Nachname: nicht leer, max. 255 Zeichen
- [x] Geburtstag: Datum in Vergangenheit, Mindestalter 18 Jahre (Stichtag: aktuelles Datum über `symfony/clock`)
- [x] E-Mail normalisiert speichern: getrimmt, Kleinbuchstaben
- [x] E-Mail eindeutig in DB (Unique-Constraint)
- [x] Passwort nur als Hash (Symfony PasswordHasher), nie im Klartext
- [x] Feld Verifizierungsstatus (bestätigt ja/nein)
- [x] Feld Löschzeitpunkt (null = nicht gelöscht, Zeit über `symfony/clock`)
- [x] Feld ausstehende E-Mail (`pendingEmail`, null = keine), normalisiert wie E-Mail, nicht eindeutig
- [x] Doctrine-Migration

### 4. Mailversand
- [x] `symfony/mailer` installieren und konfigurieren
- [x] Mailpit als Docker-Compose-Service für Dev (Mail-Catcher, Web-UI)
- [x] Test-Umgebung: `null://`-Transport, Prüfung per Mailer-Assertions
- [x] Absenderadresse per `.env`
- [x] Mails auf Deutsch, Text-Mail
- [x] Basis-URL für Links in Mails per `.env` (`framework.router.default_uri`)

### 5. Registrierung
- [x] Öffentlich, ohne Login
- [x] Eingabe: E-Mail, Passwort, Anrede, Vorname, Nachname, Geburtstag
- [x] Validierung Stammdaten wie Abschnitt 3
- [x] Passwortregeln: Mindestlänge 12, max. 4096, `PasswordStrength` Stufe medium
- [x] Neuer Account: unbestätigt
- [x] Bestätigungs-E-Mail versenden
- [x] E-Mail eines aktiven (nicht gelöschten, bestätigt oder unbestätigt) Accounts vorhanden:
  - [x] HTTP 422, Feldfehler `email` in `violations` („E-Mail bereits vergeben“)
  - [x] Datensatz unverändert
  - [x] keine Mail
- [x] Eindeutigkeitsprüfung eigene Logik statt `UniqueEntity` (gelöschte Accounts sind nicht „vergeben“, sondern werden reaktiviert)
- [x] Ausstehende E-Mail eines anderen Customers reserviert die Adresse nicht
- [x] E-Mail eines gelöschten Accounts → gleichen Datensatz reaktivieren:
  - [x] alle Eingaben überschreiben Stammdaten inkl. Passwort
  - [x] Löschzeitpunkt entfernen
  - [x] ausstehende E-Mail entfernen
  - [x] Account unbestätigt
  - [x] neue Bestätigungs-E-Mail versenden
- [x] Rate Limit: 3 Anfragen / Stunde je IP

### 6. E-Mail-Bestätigung (Registrierung und E-Mail-Änderung)
- [x] Umsetzung mit `symfonycasts/verify-email-bundle`
- [x] Eine Seite, eine API-Route für beide Fälle: Registrierung und E-Mail-Änderung
- [x] Bestätigungslink zeigt auf Web-Seite `/registrierung/bestaetigen` (Epic 2), Link-Daten als Query-Parameter, Basis-URL per `.env`
- [x] API-Endpoint `POST /api/v1/customers/verify-email`: öffentlich, nimmt Link-Daten entgegen, prüft Signatur und Ablauf
- [x] Link 24 h gültig ab Versand
- [x] Link an die zu bestätigende Adresse gebunden (Registrierung: E-Mail; Änderung: `pendingEmail`)
- [x] Erfolg → HTTP 204
- [x] Abgelaufener / manipulierter / ungültiger Link → HTTP 400, Problem Details, Account unverändert
- [x] Gelöschter Account → HTTP 400 wie ungültiger Link, Account unverändert
- [x] Fall Registrierung: gültiger Link → Account bestätigt
- [x] Fall E-Mail-Änderung: siehe Abschnitt 13
- [x] Neue Bestätigungs-E-Mail (Registrierung) anfordern per Route, Eingabe: E-Mail
- [x] Anforderung: Antwort immer gleich, unabhängig von Existenz/Status der E-Mail (kein Enumeration-Leak)
- [x] Mail nur bei unbestätigtem, nicht gelöschtem Account
- [x] Rate Limit Anforderung: 3 / Stunde je IP

### 7. Login (JWT)
- [x] Login per `json_login` + `lexik/jwt-authentication-bundle`, E-Mail + Passwort
- [x] Refresh-Token per `gesdinet/jwt-refresh-token-bundle`
- [x] Access-Token 15 min, Refresh-Token 30 Tage
- [x] Nur bestätigte, nicht gelöschte Customer (`UserChecker`)
- [x] Login nur mit aktueller E-Mail, nicht mit ausstehender E-Mail
- [x] Unbestätigt / gelöscht / falsche Daten → einheitliche Antwort „Login fehlgeschlagen“, HTTP 401, Problem Details
- [x] Login-Throttling: 5 Versuche / 15 min je E-Mail + IP (`login_throttling`, Rate Limiter)

### 8. Logout
- [x] Logout-Route
- [x] Refresh-Token invalidieren; Access-Token läuft regulär ab, keine Blocklist

### 9. Passwort vergessen
- [x] Umsetzung mit `symfonycasts/reset-password-bundle`
- [x] Reset anfordern per E-Mail-Adresse
- [x] Antwort immer gleich, unabhängig von Existenz/Status der E-Mail (kein Enumeration-Leak)
- [x] Reset nur für bestätigte, nicht gelöschte Accounts
- [x] Reset-Link per E-Mail, Ziel Web-Seite `/passwort-zuruecksetzen` (Epic 2), Token als Query-Parameter
- [x] Reset-Link 1 h gültig
- [x] Neues Passwort per Token setzen, Passwortregeln wie Registrierung
- [x] Danach alle Refresh-Tokens des Customers invalidieren
- [x] Rate Limit Anforderung: 3 / Stunde je IP

### 10. Passwort ändern
- [x] Nur als Customer angemeldet
- [x] Eingabe: aktuelles Passwort (`currentPassword`), neues Passwort
- [x] Aktuelles Passwort fehlt / falsch → HTTP 422, Feldfehler `currentPassword`
- [x] Passwortregeln wie Registrierung
- [x] Danach alle Refresh-Tokens des Customers invalidieren

### 11. Konto löschen
- [x] Nur als Customer angemeldet, nur eigenes Konto
- [x] `DELETE /api/v1/me`, aktuelles Passwort (`currentPassword`) im Request-Body
- [x] Passwort fehlt / falsch → HTTP 422, Feldfehler `currentPassword`
- [x] Soft Delete: Löschzeitpunkt setzen, kein physisches Löschen
- [x] E-Mail bleibt gespeichert
- [x] Alle Refresh-Tokens des Customers invalidieren

### 12. Profil
- [x] Nur als Customer angemeldet, nur eigenes Profil
- [x] `GET /api/v1/me`: Felder ID, E-Mail, `pendingEmail` (null, wenn keine), Anrede, Vorname, Nachname, Geburtstag
- [x] `GET /api/v1/me`: nie Passwort-Hash
- [x] `PATCH /api/v1/me`: änderbar Anrede, Vorname, Nachname, Geburtstag, E-Mail
- [x] `PATCH`-Format: `application/json`, nur gesendete Felder geändert
- [x] `PATCH`: Feld mit `null` → HTTP 422
- [x] `PATCH`: Antwort HTTP 200 mit aktualisiertem Profil (Felder wie `GET`)
- [x] `PATCH`: ein Fehler (Validierung, Rate Limit) → keine Änderung an keinem Feld, keine Mail
- [x] Validierung wie Registrierung (Abschnitt 3)
- [x] E-Mail-Änderung: Abschnitt 13

### 13. E-Mail-Änderung
- [x] Nur angemeldeter, nicht gelöschter Customer
- [x] Per `PATCH /api/v1/me`, Feld `email`
- [x] Neue E-Mail normalisiert (getrimmt, Kleinbuchstaben)
- [x] `email` = aktuelle E-Mail → keine E-Mail-Änderung, kein Fehler, `currentPassword` nicht nötig, keine Mail, `pendingEmail` unverändert
- [x] `email` ≠ aktuelle E-Mail → E-Mail-Änderung:
  - [x] `currentPassword` Pflicht; fehlt / falsch → HTTP 422, Feldfehler `currentPassword`
  - [x] Neue E-Mail gehört aktivem oder gelöschtem Account → HTTP 422, Feldfehler `email` („E-Mail bereits vergeben“), keine Mail
  - [x] Ausstehende E-Mail eines anderen Customers reserviert die Adresse nicht
  - [x] Neue E-Mail als `pendingEmail` speichern; aktuelle E-Mail bleibt gültig bis zur Bestätigung
  - [x] Bestätigungs-E-Mail an neue Adresse, Link wie Registrierung (Abschnitt 6: Seite `/registrierung/bestaetigen`, `POST /api/v1/customers/verify-email`, 24 h)
  - [x] Keine Mail an alte Adresse
  - [x] Login bleibt aktiv: keine Invalidierung von Refresh-Tokens
- [x] Erneutes `PATCH` mit anderer E-Mail → `pendingEmail` ersetzt, neue Mail, alter Link ungültig
- [x] Erneutes `PATCH` mit `email` = `pendingEmail` → neue Bestätigungs-E-Mail, alter Link ungültig
- [x] Rate Limit: 3 / Stunde je Customer für `PATCH` mit E-Mail-Änderung (`email` ≠ aktuelle E-Mail); Überschreitung → HTTP 429, Problem Details
- [x] Bestätigung (Abschnitt 6) mit gültigem Link für `pendingEmail`:
  - [x] Eindeutigkeit erneut prüfen; E-Mail inzwischen von aktivem oder gelöschtem Account belegt → HTTP 400, Problem Details, `email` unverändert, `pendingEmail` = null
  - [x] sonst: `email` = bisherige `pendingEmail`, `pendingEmail` = null
  - [x] Login bleibt aktiv: vorhandene Access-Tokens (bis Ablauf) und Refresh-Tokens weiter gültig
- [x] Link für ersetzte oder bereits bestätigte `pendingEmail` → HTTP 400 wie ungültiger Link

### 14. Fehlerformat
- [x] Alle API-Fehler als `application/problem+json` nach RFC 9457
- [x] Fachliche Fehler mit stabilem `type`-Wert je Fehlerart (zentral definiert, z. B. Enum)
- [x] Validierungsfehler (HTTP 422): Feldfehler in Erweiterung `violations` (Feldpfad + Meldung)
- [x] Fehlerformat inkl. `type`-Werte und `violations` in OpenAPI (`nelmio/api-doc-bundle`) dokumentiert

### 15. Routen
- [x] `POST /api/v1/customers` – Registrierung (201)
- [x] `POST /api/v1/customers/verify-email` – E-Mail bestätigen, Registrierung und E-Mail-Änderung (204)
- [x] `POST /api/v1/customers/verify-email/resend` – Bestätigung erneut senden
- [x] `POST /api/v1/auth/login` – Login (JWT)
- [x] `POST /api/v1/auth/token/refresh` – Token erneuern
- [x] `POST /api/v1/auth/logout` – Logout
- [x] `POST /api/v1/auth/password-reset` – Reset anfordern
- [x] `POST /api/v1/auth/password-reset/confirm` – neues Passwort mit Token
- [x] `PUT /api/v1/me/password` – Passwort ändern (204)
- [x] `GET /api/v1/me` – Profil anzeigen (200)
- [x] `PATCH /api/v1/me` – Profil ändern, inkl. E-Mail-Änderung (200)
- [x] `DELETE /api/v1/me` – Konto löschen (204)
- [x] Alle Routen in OpenAPI dokumentiert

### 16. Technische Klärung (`symfony_architect`, vor Umsetzung)
- [x] Kompatibilität `symfonycasts/verify-email-bundle` und `symfonycasts/reset-password-bundle` mit Symfony 8 / PHP 8.5 prüfen; inkompatibel → stoppen, Rückfrage
- [x] Signierte URL auf Web-Routen, die erst in Epic 2 entstehen (`/registrierung/bestaetigen`, `/passwort-zuruecksetzen`)
- [x] Eindeutigkeitsprüfung eigene Logik statt `UniqueEntity`: bei Registrierung (Reaktivierung gelöschter Accounts), bei E-Mail-Änderung und erneut bei Bestätigung der `pendingEmail`; Race Conditions über Unique-Constraint abfangen
- [x] Gemeinsame Bestätigungsroute: Unterscheidung Registrierung / E-Mail-Änderung anhand signierter Adresse (E-Mail vs. `pendingEmail`)
- [x] Alten Link ungültig machen bei erneutem `PATCH` mit gleicher `pendingEmail` (Signatur allein reicht nicht; z. B. Anforderungszeitpunkt speichern und in Signatur aufnehmen)
- [x] Login bleibt nach E-Mail-Änderung aktiv: User-Identifier in JWT und gesdinet-Refresh-Token (aktuell E-Mail) muss Änderung überstehen (z. B. Identifier = UUID, Login-Feld weiter E-Mail, oder Refresh-Tokens auf neue E-Mail umschreiben)
- [x] Firewall-/Provider-Design ohne Rollen (Entity-Provider `Customer`, `getRoles()`)

## Akzeptanzkriterien
- Registrierung mit gültigen Daten → HTTP 201, Account angelegt, unbestätigt, Bestätigungs-E-Mail versendet
- Registrierung mit E-Mail eines aktiven Accounts → HTTP 422, Feldfehler `email` in `violations`, Datensatz unverändert (Stammdaten, Passwort, Verifizierungsstatus), keine Mail
- Registrierung mit E-Mail in anderer Groß-/Kleinschreibung einer vorhandenen aktiven E-Mail → HTTP 422, Feldfehler `email`, kein zweiter Datensatz
- Registrierung mit E-Mail, die nur als `pendingEmail` eines anderen Customers existiert → HTTP 201
- E-Mail in DB in Kleinbuchstaben gespeichert
- Registrierung mit fehlendem Pflichtfeld → HTTP 422, Feldfehler in `violations`
- Registrierung mit Passwort < 12 Zeichen oder zu schwach → HTTP 422
- Registrierung mit Anrede außerhalb Herr / Frau / Divers → HTTP 422
- Registrierung mit Vorname oder Nachname > 255 Zeichen → HTTP 422
- Registrierung mit Geburtstag in Zukunft → HTTP 422
- Registrierung mit Alter < 18 Jahre (MockClock) → HTTP 422; genau 18. Geburtstag heute → akzeptiert
- Passwort in DB nur als Hash, Klartext nirgends gespeichert
- Bestätigungslink zeigt auf `<Basis-URL>/registrierung/bestaetigen`
- Bestätigungslink innerhalb 24 h → HTTP 204, Account bestätigt
- Bestätigungslink nach mehr als 24 h oder manipuliert → HTTP 400, Problem Details, Account unbestätigt
- Bestätigung erneut anfordern für unbestätigten Account → neue Bestätigungs-E-Mail versendet
- Bestätigung erneut anfordern mit unbekannter, bestätigter oder gelöschter E-Mail → identische Antwort, keine Mail
- 4. Anforderung Bestätigung erneut senden innerhalb 1 h (gleiche IP) → HTTP 429
- Login unbestätigter Account → HTTP 401, gleiche Antwort wie falsches Passwort
- Login gelöschter Account → HTTP 401, gleiche Antwort wie falsches Passwort
- Login bestätigter Account mit korrekten Daten → Access-Token + Refresh-Token
- Access-Token nach 15 min ungültig (MockClock)
- 6. Login-Fehlversuch innerhalb 15 min (gleiche E-Mail + IP) → HTTP 429
- 4. Registrierung bzw. Reset-Anforderung innerhalb 1 h (gleiche IP) → HTTP 429
- Logout → Refresh-Token danach abgelehnt
- Reset-Anforderung mit unbekannter, unbestätigter, gelöschter oder bekannter E-Mail → identische Antwort; Mail nur bei bestätigtem, nicht gelöschtem Account
- Reset-Link zeigt auf `<Basis-URL>/passwort-zuruecksetzen`, Token als Query-Parameter
- Reset mit gültigem Token innerhalb 1 h → neues Passwort gesetzt, Login mit neuem Passwort erfolgreich, mit altem abgelehnt, alte Refresh-Tokens abgelehnt
- Reset-Token nach mehr als 1 h → abgelehnt
- Passwort ändern mit korrektem aktuellem Passwort → HTTP 204, Login mit neuem Passwort erfolgreich, mit altem abgelehnt, alte Refresh-Tokens abgelehnt
- Passwort ändern mit fehlendem oder falschem aktuellem Passwort → HTTP 422, Feldfehler `currentPassword`, Passwort unverändert
- `DELETE /api/v1/me` mit korrektem Passwort → HTTP 204, Datensatz bleibt in DB, Löschzeitpunkt gesetzt, Login abgelehnt, Refresh-Tokens abgelehnt
- `DELETE /api/v1/me` mit fehlendem oder falschem Passwort → HTTP 422, Feldfehler `currentPassword`, Account unverändert
- Registrierung mit E-Mail eines gelöschten Accounts → HTTP 201, gleicher Datensatz (gleiche ID), Stammdaten und Passwort überschrieben, Löschzeitpunkt null, `pendingEmail` null, unbestätigt, Bestätigungs-E-Mail versendet, kein zweiter Datensatz
- `GET /api/v1/me` als Customer angemeldet → HTTP 200, Felder ID, E-Mail, `pendingEmail`, Anrede, Vorname, Nachname, Geburtstag, kein Passwort-Hash
- `GET /api/v1/me` ohne ausstehende E-Mail → `pendingEmail` = `null`
- `PATCH /api/v1/me` mit gültigen Daten (ohne E-Mail) → HTTP 200, Body = aktualisiertes Profil, Daten in DB geändert, `currentPassword` nicht nötig
- `PATCH /api/v1/me` mit nur einem Feld (z. B. Vorname) → nur dieses Feld geändert, übrige unverändert
- `PATCH /api/v1/me` mit Feldwert `null` → HTTP 422, Daten unverändert
- `PATCH /api/v1/me` mit ungültigen Daten (z. B. Alter < 18, Name > 255) → HTTP 422, Daten unverändert
- `PATCH /api/v1/me` mit neuer E-Mail + korrektem `currentPassword` → HTTP 200, `email` unverändert, `pendingEmail` = neue E-Mail (normalisiert), genau eine Mail, an neue Adresse, keine Mail an alte Adresse
- Bestätigungslink der E-Mail-Änderung zeigt auf `<Basis-URL>/registrierung/bestaetigen`
- `PATCH /api/v1/me` mit neuer E-Mail ohne oder mit falschem `currentPassword` → HTTP 422, Feldfehler `currentPassword`, Daten unverändert, keine Mail
- `PATCH /api/v1/me` mit E-Mail eines aktiven oder gelöschten Accounts (auch andere Groß-/Kleinschreibung) → HTTP 422, Feldfehler `email`, Daten unverändert, keine Mail
- `PATCH /api/v1/me` mit `email` = aktuelle E-Mail (auch andere Groß-/Kleinschreibung), ohne `currentPassword` → HTTP 200, keine Mail, `email` und `pendingEmail` unverändert
- `PATCH /api/v1/me` mit `email` = `pendingEmail` + korrektem `currentPassword` → HTTP 200, neue Bestätigungs-E-Mail, alter Link → HTTP 400
- Erneutes `PATCH` mit anderer E-Mail → `pendingEmail` ersetzt, alter Link → HTTP 400
- 4. `PATCH` mit E-Mail-Änderung innerhalb 1 h (gleicher Customer) → HTTP 429, Daten unverändert, keine Mail
- E-Mail-Änderung ausstehend: Login mit alter E-Mail erfolgreich, Login mit ausstehender E-Mail → HTTP 401
- E-Mail-Änderung ausstehend: vorhandene Refresh-Tokens weiter gültig
- E-Mail-Änderung bestätigt innerhalb 24 h → HTTP 204, `email` = neue E-Mail, `pendingEmail` = `null`, Login mit neuer E-Mail erfolgreich, mit alter abgelehnt
- E-Mail-Änderung bestätigt → vorhandenes Refresh-Token liefert neues Access-Token, vorhandenes Access-Token bis Ablauf gültig
- E-Mail-Änderung bestätigt nach mehr als 24 h oder manipulierter Link → HTTP 400, `email` unverändert
- E-Mail-Änderung bestätigt, neue E-Mail inzwischen vergeben → HTTP 400, `email` unverändert, `pendingEmail` = `null`
- E-Mail-Änderung bestätigt bei gelöschtem Account → HTTP 400, Account unverändert
- Bestätigungsroute ohne Access-Token erreichbar (öffentlich)
- Geschützte Routen (`/api/v1/me`, `/api/v1/me/password`, Logout) ohne gültigen Access-Token → HTTP 401
- `security.yaml`: keine `role_hierarchy`, keine `ROLE_*`-Regeln in `access_control`; `Customer` liefert keine fachliche Rolle
- Alle Fehlerantworten: Content-Type `application/problem+json`, Felder `type`, `title`, `status`
- Dev: Mails in Mailpit sichtbar (manuell prüfbar)
- Migration vorhanden
- PHPUnit, PHPStan (Level 8), PHPCS (PSR-12) grün

## Umsetzungsstand

### Erledigt
- Entwurf (`symfony_architect`)
- TDD-Zyklen 0–10 (`php_unit` Red → `implementer` Green)
- Verifikation: AK-Zuordnung vollständig
- Quality-Gate
- Fachreviews je 1×: architecture, clean_code, design, security, testquality
- Konsolidierung `main_reviewer`: Urteil `nacharbeit` (1 Major: OpenAPI-Schema `PATCH /me` alle Felder required)
- Nacharbeit erledigt, vom Haupt-Agent geprüft:
  - OpenAPI `UpdateProfileRequest` ohne required
  - `ProfileResponse.pendingEmail` required + nullable
  - 400 verify-email: `email-already-taken` dokumentiert
  - Mailpit-UI nur `127.0.0.1`, Port 1025 nicht veröffentlicht
  - Kommentar `config/routes/security.yaml` korrigiert
  - OpenAPI-summaries Delete / Logout
  - Zusatztest: Prüfreihenfolge `PATCH` (Passwort vor E-Mail-vergeben)
  - Zusatztest: Passwort-Grenzwerte 12 / 4096
- Hinweis: damals Harness mit `php_unit`/`implementer` und 5 Fachreviewern; ab jetzt `developer` + `code_reviewer`.
- `composer update 'symfony/*'` erledigt (2026-11-26): Symfony-Pakete auf 8.1.12, `composer audit` ohne Befund
- Stand:
  - Quality-Gate erneut grün nach Update: 259 Tests, PHPStan, PHPCS, Audit, Schema
  - 259 Tests grün
  - PHPStan Level 8 ok
  - PHPCS ok
  - Schema in sync
  - Manueller Durchlauf ok: Registrierung → Mailpit → Bestätigung → Login → `/me` → Löschen

### Technische Festlegungen (Umsetzung)
- Problem-`type`: `/problems/<slug>`
- Resend + Reset-Anforderung: HTTP 202, leer
- Logout: HTTP 204, auch bei unbekanntem Token
- Registrierung: HTTP 201 + Profil
- JSON camelCase (`refreshToken`, `newPassword`, `currentPassword`)
- Anrede-Werte: `herr` / `frau` / `divers`
- Login-Antwort: `{token, refreshToken}`
- Login: eigene Firewall `api_login`; Throttling zählt nur Login-Fehlschläge
- JWT-Kennung = Customer-UUID
- Reset-Bundle-Drosselung: 300 s je Account + 3 / h je IP
- Test-JWT-Schlüssel: `config/jwt/test/*.pem` (gitignored, erzeugt durch `composer test`)
- Epic 2, Pflicht für Seiten:
  - Routennamen übernehmen: `web_email_verification` (`GET /registrierung/bestaetigen`), `web_password_reset` (`GET /passwort-zuruecksetzen`)
  - YAML-Routen in `config/routes/frontend_links.yaml` ersetzen
  - Query-Parameter an API weitergeben: `id, purpose, nonce, expires, token, signature` bzw. `token`
- Passwortregel min. 12 + `PasswordStrength` medium: reines ASCII-Passwort braucht praktisch ≥ 13 Zeichen (oder Nicht-ASCII-Zeichen)

### Offene Schritte
- [x] 1. Abschluss: Ergebnis an User (Haupt-Agent)
- [x] 2. User-Freigabe der Umsetzung
- [ ] 3. Commit nur auf User-Auftrag (Skill `commit`)
- [ ] 4. Status `finished` (Haupt-Agent, nach Commit)

### Offene User-/PO-Entscheidungen (nicht blockierend für E1-F2, ggf. eigene Stories)
- Rate Limit für `currentPassword` bei `PUT /me/password` und `DELETE /me` (z. B. 5 / 15 min je Customer)
- `symfony/lock` (atomare Rate Limiter): nicht im Tech-Stack
- `symfony/messenger` (asynchroner Mailversand, beseitigt Timing-Enumeration bei Resend/Reset): nicht im Tech-Stack
- Deployment: `trusted_proxies` / `trusted_hosts`
- Timing beim Login: Dummy-Hash ODER Restrisiko
- Passwortregel 12 Zeichen + medium: so lassen ODER anpassen
- Architektur: `App\Customer` von `App\Api` entkoppeln (eigene Eingabeobjekte, Domänen-Exceptions) vor Epic 2

### Offene Minor-Befunde (optional, eigene Aufräum-Story)
- Clean Code:
  - Routen-Konstante doppelt
  - Meldungen `currentPassword` 3×
  - Constraints Register / UpdateProfile doppelt
  - Name `EmailAlreadyTaken`
  - `register()` zu lang
  - „18“ hart in Adult-Meldung
- API-Doku:
  - required / format / enum in Request-DTOs fehlen
  - 400 / 415 nicht überall dokumentiert
  - 201 ohne `Location`
  - 202 mit `text/html`
  - Login mit `text/plain` → 404 statt 415
  - Typfehler-Meldungen englisch
- Sonstiges:
  - Index auf `refresh_tokens.username`
  - `PasswordHasherFactoryInterface` statt `UserPasswordHasherInterface`
  - `access_control` ohne `methods: [POST]`

## Entscheidungen
- Dateiname / ID → `E1-F2`, Datei `E1-F2-customer.md`
- Begriff Customer vs. User → Entity `Customer`; Begriff überall Customer
- Rollen (projektweit) → keine Rollen; Zugriff = als Customer angemeldet (`IS_AUTHENTICATED_FULLY`); objektbezogene Rechte per Voter; `getRoles()` ohne fachliche Rolle, Details `symfony_architect`
- Admin → entfällt projektweit (User-Vorgabe): keine Admin-Entity, keine Admin-Firewall, kein `/admin`
- Pflichtfelder → E-Mail, Passwort, Anrede, Vorname, Nachname, Geburtstag
- E-Mail-Normalisierung → ja, getrimmt + Kleinbuchstaben; überall: Registrierung, Login, `PATCH`, Reset, Resend
- Mailversand Komponente → `symfony/mailer` (Tech-Stack)
- Mailversand Dev → Mailpit (Tech-Stack)
- Mail-Inhalt → Absender per `.env`, Deutsch, Text-Mail
- Bestätigung / Reset → `symfonycasts/verify-email-bundle` + `symfonycasts/reset-password-bundle` (Tech-Stack)
- Bestätigungslink Ziel → Web-Seite aus Epic 2, Basis-URL per `.env`
- Bestätigung abgelaufen → neue Bestätigungs-E-Mail per Route anfordern
- Passwortregeln → min. 12, max. 4096, `PasswordStrength` medium
- Login-Art → API-Login JWT (Lexik) + Refresh-Token (gesdinet)
- Logout → Refresh-Token invalidieren, keine Access-Token-Blocklist
- Token-Laufzeiten → Access 15 min, Refresh 30 Tage
- Throttling → Login 5 / 15 min je E-Mail + IP; Registrierung + Reset-Anforderung 3 / h je IP
- Login-Fehlermeldung → einheitlich „Login fehlgeschlagen“
- Reset-Gültigkeit → 1 h
- Reset-Enumeration → immer gleiche Antwort
- Reset-Berechtigung → nur bestätigte und nicht gelöschte Accounts (vom Auftraggeber bestätigt)
- Passwort ändern → aktuelles Passwort erforderlich
- Passwort ändern / Reset → alle Refresh-Tokens invalidieren
- Konto löschen → aktuelles Passwort erforderlich
- Konto löschen Daten → E-Mail bleibt, Neuregistrierung reaktiviert Account
- Konto löschen Tokens → Refresh-Tokens invalidieren
- Routen → Vorschlag angenommen; `PATCH /me/password` → `PUT /me/password` (Passwort vollständig ersetzt); übrige POST-Routen passend (Aktionen, Lexik `json_login` und gesdinet erwarten POST)
- Fehlerformat → `application/problem+json` nach RFC 9457, stabile `type`-Werte, Feldfehler in `violations`
- Konto löschen – Route → A: `DELETE /api/v1/me`, Passwort im Request-Body
- Anrede – Werte → A: Herr, Frau, Divers
- Geburtstag – Regeln → A + B: Datum in Vergangenheit, Mindestalter 18 Jahre
- Namen – Länge → B: Vorname / Nachname je max. 255 Zeichen
- Reaktivierung gelöschter Account → A: neue Eingaben überschreiben alle Daten inkl. Passwort, Löschzeitpunkt entfernt, unbestätigt, neue Bestätigungs-E-Mail
- Bestätigung erneut senden → A: immer gleiche Antwort, Mail nur bei unbestätigtem, nicht gelöschtem Account, 3 / h je IP
- Link-Ziele (Epic 2) → A: `/registrierung/bestaetigen` und `/passwort-zuruecksetzen`, Daten/Token als Query-Parameter
- Profil → C: `GET` + `PATCH /api/v1/me` Teil dieser Story
- Registrierung – E-Mail eines aktiven Accounts → nichts ändern, Fehler „E-Mail bereits vergeben“; Option C (immer 201, kein Enumeration-Schutz) nicht gewählt
- Profil – Felder → B: `GET` ID, E-Mail, `pendingEmail`, Anrede, Vorname, Nachname, Geburtstag; `PATCH` Anrede, Vorname, Nachname, Geburtstag, E-Mail mit Bestätigung
- Profil – `PATCH`-Format → A: `application/json`, nur gesendete Felder geändert, `null` → 422, Antwort HTTP 200 mit aktualisiertem Profil
- Registrierung – HTTP-Status „E-Mail bereits vergeben“ → B: HTTP 422, Feldfehler `email` in `violations`
- `currentPassword` → Pflicht bei E-Mail-Änderung, Passwort ändern, `DELETE /me`; fehlt / falsch → HTTP 422, Feldfehler `currentPassword` (bestätigt)
- E-Mail-Änderung – Ablauf (User-Vorgabe) → nur angemeldeter, nicht gelöschter Customer; neue E-Mail als `pendingEmail`; alte E-Mail gültig bis Bestätigung; Bestätigung überschreibt alte E-Mail
- E-Mail-Änderung – neue E-Mail vergeben (aktiv oder gelöscht) → HTTP 422 „E-Mail bereits vergeben“; bei Bestätigung erneut prüfen, inzwischen vergeben → abgelehnt, `pendingEmail` verworfen
- E-Mail-Änderung – Zugriff Bestätigung → öffentlich, gleiche Seite `/registrierung/bestaetigen` und gleiche Route `POST /api/v1/customers/verify-email` wie Registrierung, 24 h; keine eigene Seite `/email-aendern/bestaetigen`, keine Route `POST /api/v1/me/email/verify`
- E-Mail-Änderung – Hinweis-Mail an alte Adresse → entfällt
- E-Mail-Änderung – Refresh-Tokens → keine Invalidierung, Login bleibt aktiv
- E-Mail-Änderung – `email` = aktuelle E-Mail → keine Änderung, kein Fehler, kein `currentPassword` nötig, keine Mail; `email` = `pendingEmail` → neue Bestätigungs-E-Mail, alter Link ungültig
- E-Mail-Änderung – Rate Limit → 3 / h je Customer
- Bestätigungsroute – Antworten (PO-Entscheidung) → Erfolg HTTP 204; ungültig / abgelaufen / manipuliert / gelöschter Account / ersetzte `pendingEmail` / E-Mail inzwischen vergeben → HTTP 400, Problem Details, eigener `type` je Fehlerart
- Rate Limit E-Mail-Änderung – Zählung (PO-Entscheidung) → zählt `PATCH` mit `email` ≠ aktueller E-Mail; Überschreitung → HTTP 429, gesamter `PATCH` ohne Änderung
- Gelöschter Account mit offener `pendingEmail` (PO-Entscheidung) → Bestätigung abgelehnt; Reaktivierung setzt `pendingEmail` = null
- Umsetzung (User-Vorgabe) → Symfony-Standardlösungen bevorzugen; Eigenbau nur für JSON-API-Schicht, Problem Details, Soft Delete / Reaktivierung, ausstehende E-Mail
- Account-Pre-Hijacking (User-Entscheidung) → Restrisiko akzeptiert, keine Umsetzung; Re-Registrierung auf unbestätigtes Konto weiterhin HTTP 422 „E-Mail bereits vergeben“

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

## Developer-Prompt
```text
ZIEL
Customer-Backend als REST-API unter /api/v1 (Registrierung, Login, Kontoverwaltung, Profil), siehe Aufgaben 1–16 und Akzeptanzkriterien der Datei.

VORAB / RISIKEN
- Aufgabe 16 zuerst klären (symfony_architect). Bundles inkompatibel mit Symfony 8 / PHP 8.5 → stoppen, Rückfrage.
- Web-Seiten /registrierung/bestaetigen und /passwort-zuruecksetzen existieren erst in Epic 2; Links in Mails zeigen schon darauf.

VORGABEN
- Symfony-Standard bevorzugen (Entscheidung „Umsetzung“): make:user, verify-email-/reset-password-Bundle nur als Logik mit JSON-Controllern, json_login, login_throttling, UserChecker, Validator-Constraints, #[MapRequestPayload].
- Eigenbau nur: JSON-API-Schicht, Problem Details, Soft Delete / Reaktivierung, pendingEmail.
- Jedes AK durch Test abgedeckt, Ausnahme Mailpit (manuell).

ABLAUF
Skill feature-umsetzen.
```
