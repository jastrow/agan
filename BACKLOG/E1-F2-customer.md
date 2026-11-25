---
id: E1-F2
titel: Customer – Registrierung, Login, Kontoverwaltung, Profil (Backend)
epic: E1
status: promptready
voraussetzungen:
  - E1-F1
---

# E1-F2: Customer – Registrierung, Login, Kontoverwaltung, Profil (Backend)

## User Story
Als Besucher will ich mich als Customer registrieren, per E-Mail bestätigen, anmelden und mein Konto selbst verwalten (Profil, E-Mail ändern, Passwort ändern, Passwort zurücksetzen, Konto löschen). Nutzen: eigener, gesicherter Zugang zum Warenkorb-System.

## Aufgaben

### 1. Umfang
- [ ] Nur Backend (Symfony), REST-API unter `/api/v1`, kein Frontend
- [ ] Keine Zwei-Faktor-Authentifizierung
- [ ] Einzige Benutzer-Entity: `Customer`

### 2. Security / Zugriff (ohne Rollen)
- [ ] Keine Rollen: keine `ROLE_*`-Rollen, keine `role_hierarchy`
- [ ] Firewall für `/api`: stateless, JWT, Entity-Provider `Customer`, Login-Feld E-Mail
- [ ] `getRoles()` von `Customer` liefert keine fachliche Rolle (technische Umsetzung: `symfony_architect`)
- [ ] Geschützte Routen: Zugriff = als Customer angemeldet (`IS_AUTHENTICATED_FULLY`)
- [ ] Öffentliche Routen (Registrierung, Bestätigung, erneut senden, Login, Token erneuern, Reset): `PUBLIC_ACCESS`
- [ ] `access_control` ohne `ROLE_*`-Regeln
- [ ] Objektbezogene Rechte später per Voter (z. B. Warenkorb); in dieser Story nur eigene Daten über `/me`

### 3. Customer-Entity
- [ ] Entity `Customer`, ID als UUID (`symfony/uid`)
- [ ] Felder: E-Mail, Passwort-Hash, Anrede, Vorname, Nachname, Geburtstag (alle Pflicht)
- [ ] Anrede als Enum, Werte: Herr, Frau, Divers
- [ ] Vorname, Nachname: nicht leer, max. 255 Zeichen
- [ ] Geburtstag: Datum in Vergangenheit, Mindestalter 18 Jahre (Stichtag: aktuelles Datum über `symfony/clock`)
- [ ] E-Mail normalisiert speichern: getrimmt, Kleinbuchstaben
- [ ] E-Mail eindeutig in DB (Unique-Constraint)
- [ ] Passwort nur als Hash (Symfony PasswordHasher), nie im Klartext
- [ ] Feld Verifizierungsstatus (bestätigt ja/nein)
- [ ] Feld Löschzeitpunkt (null = nicht gelöscht, Zeit über `symfony/clock`)
- [ ] Feld ausstehende E-Mail (`pendingEmail`, null = keine), normalisiert wie E-Mail, nicht eindeutig
- [ ] Doctrine-Migration

### 4. Mailversand
- [ ] `symfony/mailer` installieren und konfigurieren
- [ ] Mailpit als Docker-Compose-Service für Dev (Mail-Catcher, Web-UI)
- [ ] Test-Umgebung: `null://`-Transport, Prüfung per Mailer-Assertions
- [ ] Absenderadresse per `.env`
- [ ] Mails auf Deutsch, Text-Mail
- [ ] Basis-URL für Links in Mails per `.env` (`framework.router.default_uri`)

### 5. Registrierung
- [ ] Öffentlich, ohne Login
- [ ] Eingabe: E-Mail, Passwort, Anrede, Vorname, Nachname, Geburtstag
- [ ] Validierung Stammdaten wie Abschnitt 3
- [ ] Passwortregeln: Mindestlänge 12, max. 4096, `PasswordStrength` Stufe medium
- [ ] Neuer Account: unbestätigt
- [ ] Bestätigungs-E-Mail versenden
- [ ] E-Mail eines aktiven (nicht gelöschten, bestätigt oder unbestätigt) Accounts vorhanden:
  - [ ] HTTP 422, Feldfehler `email` in `violations` („E-Mail bereits vergeben“)
  - [ ] Datensatz unverändert
  - [ ] keine Mail
- [ ] Eindeutigkeitsprüfung eigene Logik statt `UniqueEntity` (gelöschte Accounts sind nicht „vergeben“, sondern werden reaktiviert)
- [ ] Ausstehende E-Mail eines anderen Customers reserviert die Adresse nicht
- [ ] E-Mail eines gelöschten Accounts → gleichen Datensatz reaktivieren:
  - [ ] alle Eingaben überschreiben Stammdaten inkl. Passwort
  - [ ] Löschzeitpunkt entfernen
  - [ ] ausstehende E-Mail entfernen
  - [ ] Account unbestätigt
  - [ ] neue Bestätigungs-E-Mail versenden
- [ ] Rate Limit: 3 Anfragen / Stunde je IP

### 6. E-Mail-Bestätigung (Registrierung und E-Mail-Änderung)
- [ ] Umsetzung mit `symfonycasts/verify-email-bundle`
- [ ] Eine Seite, eine API-Route für beide Fälle: Registrierung und E-Mail-Änderung
- [ ] Bestätigungslink zeigt auf Web-Seite `/registrierung/bestaetigen` (Epic 2), Link-Daten als Query-Parameter, Basis-URL per `.env`
- [ ] API-Endpoint `POST /api/v1/customers/verify-email`: öffentlich, nimmt Link-Daten entgegen, prüft Signatur und Ablauf
- [ ] Link 24 h gültig ab Versand
- [ ] Link an die zu bestätigende Adresse gebunden (Registrierung: E-Mail; Änderung: `pendingEmail`)
- [ ] Erfolg → HTTP 204
- [ ] Abgelaufener / manipulierter / ungültiger Link → HTTP 400, Problem Details, Account unverändert
- [ ] Gelöschter Account → HTTP 400 wie ungültiger Link, Account unverändert
- [ ] Fall Registrierung: gültiger Link → Account bestätigt
- [ ] Fall E-Mail-Änderung: siehe Abschnitt 13
- [ ] Neue Bestätigungs-E-Mail (Registrierung) anfordern per Route, Eingabe: E-Mail
- [ ] Anforderung: Antwort immer gleich, unabhängig von Existenz/Status der E-Mail (kein Enumeration-Leak)
- [ ] Mail nur bei unbestätigtem, nicht gelöschtem Account
- [ ] Rate Limit Anforderung: 3 / Stunde je IP

### 7. Login (JWT)
- [ ] Login per `json_login` + `lexik/jwt-authentication-bundle`, E-Mail + Passwort
- [ ] Refresh-Token per `gesdinet/jwt-refresh-token-bundle`
- [ ] Access-Token 15 min, Refresh-Token 30 Tage
- [ ] Nur bestätigte, nicht gelöschte Customer (`UserChecker`)
- [ ] Login nur mit aktueller E-Mail, nicht mit ausstehender E-Mail
- [ ] Unbestätigt / gelöscht / falsche Daten → einheitliche Antwort „Login fehlgeschlagen“, HTTP 401, Problem Details
- [ ] Login-Throttling: 5 Versuche / 15 min je E-Mail + IP (`login_throttling`, Rate Limiter)

### 8. Logout
- [ ] Logout-Route
- [ ] Refresh-Token invalidieren; Access-Token läuft regulär ab, keine Blocklist

### 9. Passwort vergessen
- [ ] Umsetzung mit `symfonycasts/reset-password-bundle`
- [ ] Reset anfordern per E-Mail-Adresse
- [ ] Antwort immer gleich, unabhängig von Existenz/Status der E-Mail (kein Enumeration-Leak)
- [ ] Reset nur für bestätigte, nicht gelöschte Accounts
- [ ] Reset-Link per E-Mail, Ziel Web-Seite `/passwort-zuruecksetzen` (Epic 2), Token als Query-Parameter
- [ ] Reset-Link 1 h gültig
- [ ] Neues Passwort per Token setzen, Passwortregeln wie Registrierung
- [ ] Danach alle Refresh-Tokens des Customers invalidieren
- [ ] Rate Limit Anforderung: 3 / Stunde je IP

### 10. Passwort ändern
- [ ] Nur als Customer angemeldet
- [ ] Eingabe: aktuelles Passwort (`currentPassword`), neues Passwort
- [ ] Aktuelles Passwort fehlt / falsch → HTTP 422, Feldfehler `currentPassword`
- [ ] Passwortregeln wie Registrierung
- [ ] Danach alle Refresh-Tokens des Customers invalidieren

### 11. Konto löschen
- [ ] Nur als Customer angemeldet, nur eigenes Konto
- [ ] `DELETE /api/v1/me`, aktuelles Passwort (`currentPassword`) im Request-Body
- [ ] Passwort fehlt / falsch → HTTP 422, Feldfehler `currentPassword`
- [ ] Soft Delete: Löschzeitpunkt setzen, kein physisches Löschen
- [ ] E-Mail bleibt gespeichert
- [ ] Alle Refresh-Tokens des Customers invalidieren

### 12. Profil
- [ ] Nur als Customer angemeldet, nur eigenes Profil
- [ ] `GET /api/v1/me`: Felder ID, E-Mail, `pendingEmail` (null, wenn keine), Anrede, Vorname, Nachname, Geburtstag
- [ ] `GET /api/v1/me`: nie Passwort-Hash
- [ ] `PATCH /api/v1/me`: änderbar Anrede, Vorname, Nachname, Geburtstag, E-Mail
- [ ] `PATCH`-Format: `application/json`, nur gesendete Felder geändert
- [ ] `PATCH`: Feld mit `null` → HTTP 422
- [ ] `PATCH`: Antwort HTTP 200 mit aktualisiertem Profil (Felder wie `GET`)
- [ ] `PATCH`: ein Fehler (Validierung, Rate Limit) → keine Änderung an keinem Feld, keine Mail
- [ ] Validierung wie Registrierung (Abschnitt 3)
- [ ] E-Mail-Änderung: Abschnitt 13

### 13. E-Mail-Änderung
- [ ] Nur angemeldeter, nicht gelöschter Customer
- [ ] Per `PATCH /api/v1/me`, Feld `email`
- [ ] Neue E-Mail normalisiert (getrimmt, Kleinbuchstaben)
- [ ] `email` = aktuelle E-Mail → keine E-Mail-Änderung, kein Fehler, `currentPassword` nicht nötig, keine Mail, `pendingEmail` unverändert
- [ ] `email` ≠ aktuelle E-Mail → E-Mail-Änderung:
  - [ ] `currentPassword` Pflicht; fehlt / falsch → HTTP 422, Feldfehler `currentPassword`
  - [ ] Neue E-Mail gehört aktivem oder gelöschtem Account → HTTP 422, Feldfehler `email` („E-Mail bereits vergeben“), keine Mail
  - [ ] Ausstehende E-Mail eines anderen Customers reserviert die Adresse nicht
  - [ ] Neue E-Mail als `pendingEmail` speichern; aktuelle E-Mail bleibt gültig bis zur Bestätigung
  - [ ] Bestätigungs-E-Mail an neue Adresse, Link wie Registrierung (Abschnitt 6: Seite `/registrierung/bestaetigen`, `POST /api/v1/customers/verify-email`, 24 h)
  - [ ] Keine Mail an alte Adresse
  - [ ] Login bleibt aktiv: keine Invalidierung von Refresh-Tokens
- [ ] Erneutes `PATCH` mit anderer E-Mail → `pendingEmail` ersetzt, neue Mail, alter Link ungültig
- [ ] Erneutes `PATCH` mit `email` = `pendingEmail` → neue Bestätigungs-E-Mail, alter Link ungültig
- [ ] Rate Limit: 3 / Stunde je Customer für `PATCH` mit E-Mail-Änderung (`email` ≠ aktuelle E-Mail); Überschreitung → HTTP 429, Problem Details
- [ ] Bestätigung (Abschnitt 6) mit gültigem Link für `pendingEmail`:
  - [ ] Eindeutigkeit erneut prüfen; E-Mail inzwischen von aktivem oder gelöschtem Account belegt → HTTP 400, Problem Details, `email` unverändert, `pendingEmail` = null
  - [ ] sonst: `email` = bisherige `pendingEmail`, `pendingEmail` = null
  - [ ] Login bleibt aktiv: vorhandene Access-Tokens (bis Ablauf) und Refresh-Tokens weiter gültig
- [ ] Link für ersetzte oder bereits bestätigte `pendingEmail` → HTTP 400 wie ungültiger Link

### 14. Fehlerformat
- [ ] Alle API-Fehler als `application/problem+json` nach RFC 9457
- [ ] Fachliche Fehler mit stabilem `type`-Wert je Fehlerart (zentral definiert, z. B. Enum)
- [ ] Validierungsfehler (HTTP 422): Feldfehler in Erweiterung `violations` (Feldpfad + Meldung)
- [ ] Fehlerformat inkl. `type`-Werte und `violations` in OpenAPI (`nelmio/api-doc-bundle`) dokumentiert

### 15. Routen
- [ ] `POST /api/v1/customers` – Registrierung (201)
- [ ] `POST /api/v1/customers/verify-email` – E-Mail bestätigen, Registrierung und E-Mail-Änderung (204)
- [ ] `POST /api/v1/customers/verify-email/resend` – Bestätigung erneut senden
- [ ] `POST /api/v1/auth/login` – Login (JWT)
- [ ] `POST /api/v1/auth/token/refresh` – Token erneuern
- [ ] `POST /api/v1/auth/logout` – Logout
- [ ] `POST /api/v1/auth/password-reset` – Reset anfordern
- [ ] `POST /api/v1/auth/password-reset/confirm` – neues Passwort mit Token
- [ ] `PUT /api/v1/me/password` – Passwort ändern (204)
- [ ] `GET /api/v1/me` – Profil anzeigen (200)
- [ ] `PATCH /api/v1/me` – Profil ändern, inkl. E-Mail-Änderung (200)
- [ ] `DELETE /api/v1/me` – Konto löschen (204)
- [ ] Alle Routen in OpenAPI dokumentiert

### 16. Technische Klärung (`symfony_architect`, vor Umsetzung)
- [ ] Kompatibilität `symfonycasts/verify-email-bundle` und `symfonycasts/reset-password-bundle` mit Symfony 8 / PHP 8.5 prüfen; inkompatibel → stoppen, Rückfrage
- [ ] Signierte URL auf Web-Routen, die erst in Epic 2 entstehen (`/registrierung/bestaetigen`, `/passwort-zuruecksetzen`)
- [ ] Eindeutigkeitsprüfung eigene Logik statt `UniqueEntity`: bei Registrierung (Reaktivierung gelöschter Accounts), bei E-Mail-Änderung und erneut bei Bestätigung der `pendingEmail`; Race Conditions über Unique-Constraint abfangen
- [ ] Gemeinsame Bestätigungsroute: Unterscheidung Registrierung / E-Mail-Änderung anhand signierter Adresse (E-Mail vs. `pendingEmail`)
- [ ] Alten Link ungültig machen bei erneutem `PATCH` mit gleicher `pendingEmail` (Signatur allein reicht nicht; z. B. Anforderungszeitpunkt speichern und in Signatur aufnehmen)
- [ ] Login bleibt nach E-Mail-Änderung aktiv: User-Identifier in JWT und gesdinet-Refresh-Token (aktuell E-Mail) muss Änderung überstehen (z. B. Identifier = UUID, Login-Feld weiter E-Mail, oder Refresh-Tokens auf neue E-Mail umschreiben)
- [ ] Firewall-/Provider-Design ohne Rollen (Entity-Provider `Customer`, `getRoles()`)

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

## Entscheidungen
- Dateiname / ID → `E1-F2`, Datei `E1-F2-customer.md`
- Begriff Customer vs. User → Entity `Customer`; Begriff überall Customer
- Rollen (projektweit) → keine Rollen; Zugriff = als Customer angemeldet (`IS_AUTHENTICATED_FULLY`); objektbezogene Rechte per Voter; `getRoles()` ohne fachliche Rolle, Details `symfony_architect`
- Admin → entfällt projektweit (User-Vorgabe): keine Admin-Entity, keine Admin-Firewall, kein `/admin`
- Pflichtfelder → E-Mail, Passwort, Anrede, Vorname, Nachname, Geburtstag
- E-Mail-Normalisierung → ja, getrimmt + Kleinbuchstaben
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

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

## Developer-Prompt
```text
ZIEL
Customer-Backend als REST-API unter /api/v1: Registrierung mit E-Mail-Bestätigung, Login (JWT + Refresh-Token), Logout, Passwort vergessen/ändern, Profil anzeigen/ändern inkl. E-Mail-Änderung mit Bestätigung, Konto löschen (Soft Delete). Keine Rollen, kein Admin, kein Frontend.

KONTEXT
- Backlog: BACKLOG/E1-F2-customer.md (nur lesen; vollständige Aufgaben, AK, Entscheidungen dort).
- Voraussetzung E1-F1 (Backend-Setup: Docker, Symfony, Lexik JWT, gesdinet, nelmio, Foundry, DAMA) ist umgesetzt.
- Tech-Stack: CLAUDE.md. Symfony 8.x, PHP 8.5, PostgreSQL. Alle Befehle im Container.
- Fachbegriffe: glossar.md (Customer, Bestätigter Account, Soft Delete, Reaktivierung, Problem Details, Ausstehende E-Mail).
- Relevante Dateien: config/packages/security.yaml, config/packages/lexik_jwt_authentication.yaml, config/packages/gesdinet_jwt_refresh_token.yaml, config/packages/rate_limiter.yaml, compose.yaml (Mailpit), .env, migrations/, src/, tests/.
- Web-Seiten /registrierung/bestaetigen und /passwort-zuruecksetzen entstehen erst in Epic 2; Links in Mails zeigen bereits darauf (Basis-URL per .env, framework.router.default_uri).

VORAB: TECHNISCHE KLÄRUNG (symfony_architect)
1. Kompatibilität symfonycasts/verify-email-bundle und symfonycasts/reset-password-bundle mit Symfony 8 / PHP 8.5. Inkompatibel → STOPPEN, Rückfrage.
2. Signierte URL auf Web-Routen, die noch nicht existieren (/registrierung/bestaetigen, /passwort-zuruecksetzen).
3. Eindeutigkeitsprüfung eigene Logik statt UniqueEntity: Registrierung (Reaktivierung gelöschter Accounts), E-Mail-Änderung, erneut bei Bestätigung der pendingEmail; Race Conditions über Unique-Constraint abfangen. pendingEmail anderer Customer reserviert keine Adresse.
4. Gemeinsame Bestätigungsroute: Unterscheidung Registrierung / E-Mail-Änderung anhand signierter Adresse (email vs. pendingEmail).
5. Alter Link ungültig bei erneutem PATCH mit gleicher pendingEmail (z. B. Anforderungszeitpunkt speichern und in Signatur aufnehmen).
6. Login bleibt nach E-Mail-Änderung aktiv: User-Identifier in JWT und gesdinet-Refresh-Token muss E-Mail-Wechsel überstehen (z. B. Identifier = UUID bei Login-Feld E-Mail, oder Refresh-Tokens umschreiben).
7. Firewall-/Provider-Design ohne Rollen (Entity-Provider Customer, getRoles() ohne fachliche Rolle, IS_AUTHENTICATED_FULLY).

UMSETZUNG: SYMFONY-STANDARD BEVORZUGEN
- make:user (Entity Customer, Login-Feld E-Mail, PasswordHasher).
- make:registration-form / symfonycasts/verify-email-bundle für Bestätigungslink (nur Verify-Logik übernehmen; JSON-Controller statt Formular/Twig).
- make:reset-password / symfonycasts/reset-password-bundle für Passwort vergessen (JSON-Controller statt Formular/Twig).
- json_login + lexik/jwt-authentication-bundle für Login; gesdinet/jwt-refresh-token-bundle für Refresh/Logout.
- login_throttling für Login-Drosselung; symfony/rate-limiter für übrige Limits.
- UserChecker für "nur bestätigt und nicht gelöscht".
- Validator-Constraints: PasswordStrength, Length, NotBlank, Email usw.; #[MapRequestPayload] für DTOs.
- Eigenbau nur wo Standard nicht reicht: JSON-API-Schicht (Controller, DTOs), Problem Details (RFC 9457), Soft Delete / Reaktivierung, ausstehende E-Mail (pendingEmail).
- Keine Rollen, kein Admin, keine role_hierarchy, keine ROLE_*-Regeln.

AUFGABEN
1. Entity Customer: UUID (symfony/uid); E-Mail (normalisiert: trim + lowercase, Unique-Constraint), Passwort-Hash, Anrede (Enum Herr/Frau/Divers), Vorname, Nachname (nicht leer, max. 255), Geburtstag (Vergangenheit, Mindestalter 18 über symfony/clock), Verifizierungsstatus, Löschzeitpunkt (null = aktiv), pendingEmail (null, normalisiert, nicht eindeutig). Migration.
2. Mail: symfony/mailer, Mailpit als Compose-Service (Dev), null://-Transport im Test, Absender per .env, Deutsch, Text-Mail.
3. Security: Firewall ^/api stateless, JWT, Entity-Provider Customer. Öffentlich (PUBLIC_ACCESS): Registrierung, verify-email, resend, Login, Token-Refresh, Password-Reset (+ confirm). Übrige: IS_AUTHENTICATED_FULLY.
4. Registrierung POST /api/v1/customers (201): Pflichtfelder E-Mail, Passwort (min. 12, max. 4096, PasswordStrength medium), Anrede, Vorname, Nachname, Geburtstag. Account unbestätigt, Bestätigungs-Mail. E-Mail eines aktiven Accounts → 422, violations.email „E-Mail bereits vergeben“, keine Änderung, keine Mail. E-Mail eines gelöschten Accounts → Reaktivierung: gleicher Datensatz, alle Daten inkl. Passwort überschrieben, Löschzeitpunkt null, pendingEmail null, unbestätigt, neue Mail. Rate Limit 3/h je IP.
5. Bestätigung POST /api/v1/customers/verify-email (öffentlich, 204): eine Route + eine Seite (/registrierung/bestaetigen) für Registrierung UND E-Mail-Änderung. Link 24 h, an zu bestätigende Adresse gebunden. Registrierung → Account bestätigt. E-Mail-Änderung → Eindeutigkeit erneut prüfen; vergeben → 400, pendingEmail = null; sonst email = pendingEmail, pendingEmail = null. Ungültig/abgelaufen/manipuliert/gelöscht/ersetzte pendingEmail → 400 Problem Details, eigener type je Fehlerart.
6. Resend POST /api/v1/customers/verify-email/resend: Eingabe E-Mail, Antwort immer gleich, Mail nur bei unbestätigtem, nicht gelöschtem Account, 3/h je IP.
7. Login POST /api/v1/auth/login (json_login, Lexik): Access 15 min, Refresh 30 Tage (gesdinet, POST /api/v1/auth/token/refresh). Nur bestätigt + nicht gelöscht (UserChecker). Nur aktuelle E-Mail, nicht pendingEmail. Fehler einheitlich 401 „Login fehlgeschlagen“, Problem Details. Throttling 5/15 min je E-Mail + IP.
8. Logout POST /api/v1/auth/logout: Refresh-Token invalidieren, keine Access-Token-Blocklist.
9. Passwort vergessen POST /api/v1/auth/password-reset + /confirm: Antwort immer gleich, Mail nur bei bestätigtem, nicht gelöschtem Account, Link auf /passwort-zuruecksetzen (Token als Query-Parameter), 1 h, Passwortregeln wie Registrierung, danach alle Refresh-Tokens invalidieren, 3/h je IP.
10. Passwort ändern PUT /api/v1/me/password (204): currentPassword + neues Passwort; currentPassword fehlt/falsch → 422 violations.currentPassword; danach alle Refresh-Tokens invalidieren.
11. Konto löschen DELETE /api/v1/me (204): currentPassword im Body; fehlt/falsch → 422 violations.currentPassword; Soft Delete (Löschzeitpunkt), E-Mail bleibt, alle Refresh-Tokens invalidieren.
12. Profil GET /api/v1/me (200): ID, email, pendingEmail (null wenn keine), Anrede, Vorname, Nachname, Geburtstag; nie Passwort-Hash.
13. Profil PATCH /api/v1/me (200, Body wie GET): application/json, nur gesendete Felder, null → 422; ein Fehler → keine Änderung an keinem Feld, keine Mail.
14. E-Mail-Änderung (PATCH-Feld email, nur angemeldet + nicht gelöscht):
    - email = aktuelle E-Mail → keine Änderung, kein Fehler, kein currentPassword nötig, keine Mail.
    - email ≠ aktuelle E-Mail → currentPassword Pflicht (fehlt/falsch → 422); vergeben (aktiv oder gelöscht) → 422 violations.email; sonst pendingEmail setzen, Bestätigungs-Mail an neue Adresse (gleicher Link/Route wie Registrierung), alte E-Mail bleibt gültig.
    - email = pendingEmail → neue Mail, alter Link ungültig. Andere neue E-Mail → pendingEmail ersetzt, alter Link ungültig.
    - Keine Mail an alte Adresse. Keine Invalidierung von Refresh-Tokens (Login bleibt aktiv, auch nach Bestätigung).
    - Rate Limit 3/h je Customer (zählt PATCH mit email ≠ aktueller E-Mail); Überschreitung → 429, keine Änderung.
15. Fehlerformat: alle API-Fehler application/problem+json (RFC 9457), stabile type-Werte zentral (Enum), Feldfehler in violations (Feldpfad + Meldung). In OpenAPI (nelmio) dokumentiert, inkl. aller Routen.

ENTSCHEIDUNGEN / VORGABEN
- Keine Rollen, kein Admin. Zugriff = als Customer angemeldet; objektbezogene Rechte später per Voter.
- Zeit nur über symfony/clock (ClockInterface, MockClock im Test).
- E-Mail-Normalisierung trim + lowercase, überall (Registrierung, Login, PATCH, Reset, Resend).
- Mails Deutsch, Text, Absender per .env.
- PUT für /me/password, POST für Aktionen.
- Weitere Details: Abschnitt "Entscheidungen" in BACKLOG/E1-F2-customer.md.

AKZEPTANZKRITERIEN
- Vollständige Liste: Abschnitt "Akzeptanzkriterien" in BACKLOG/E1-F2-customer.md. Jedes AK durch mindestens einen Test abgedeckt (Ausnahme: Mailpit manuell).
- Kern: Registrierung 201 / 422-Fälle / Reaktivierung gleiche ID; Bestätigung 204 / 400; Resend ohne Enumeration-Leak; Login nur bestätigt, 401 einheitlich, 429 nach 5 Fehlversuchen; Logout invalidiert Refresh-Token; Reset 1 h, alte Refresh-Tokens abgelehnt; Passwort ändern 204/422; DELETE 204/422, Soft Delete; GET/PATCH /me inkl. pendingEmail; E-Mail-Änderung: pendingEmail, Link auf /registrierung/bestaetigen, keine Mail an alte Adresse, alter Link nach erneutem PATCH 400, 429 ab 4. Änderung/h, nach Bestätigung Login mit neuer E-Mail, alte E-Mail abgelehnt, vorhandene Refresh-Tokens weiter gültig; geschützte Routen ohne Token 401; security.yaml ohne ROLE_*/role_hierarchy; alle Fehler application/problem+json mit type/title/status; Migration vorhanden.

VORGEHEN
- TDD gemäß .claude/rules/TDD.md.
- Code-Style gemäß .claude/rules/code_style.md.
- Best Practices gemäß Skill `best-practice` (.claude/skills/best-practice/SKILL.md).
- Ablauf gemäß .claude/agents/orchestrierer.md (symfony_architect → php_unit → implementer → php_unit → Quality-Gate → Review).

ABSCHLUSS
- composer test (PHPUnit), composer stan (PHPStan Level 8), composer cs (PHPCS PSR-12) im Container grün.

VERBOTE
- Keine Änderungen an BACKLOG/.
- Keine neuen Komponenten außerhalb des Tech-Stacks (CLAUDE.md) ohne Rückfrage.
- Keine Rollen, kein Admin.
```
