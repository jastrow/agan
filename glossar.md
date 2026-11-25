# Glossar

| Begriff | Bedeutung |
|---|---|
| Health-Endpoint | `GET /api/v1/health`. Öffentlicher Status-Check ohne JWT, inkl. DB-Verbindung. DB ok → HTTP `200`, `{"status":"ok","database":"ok"}`. DB nicht erreichbar → HTTP `503`, `{"status":"error","database":"error"}`. Quelle: `BACKLOG/E1-F1-techstack-setup.md`. |
| Customer | Registrierter Endkunde mit Konto. Entity `Customer`. Keine Rollen: Zugriff = als Customer angemeldet. Pflichtfelder: E-Mail, Passwort, Anrede, Vorname, Nachname, Geburtstag. Quelle: `BACKLOG/E1-F2-customer.md`. |
| Bestätigter Account | Customer hat E-Mail über Bestätigungslink (24 h gültig) bestätigt. Voraussetzung für Login und Passwort-Reset. Quelle: `BACKLOG/E1-F2-customer.md`. |
| Soft Delete / gelöschter Account | Customer per Löschzeitpunkt als gelöscht markiert. Datensatz und E-Mail bleiben, kein physisches Löschen. Login, Reset und Bestätigung nicht möglich. Quelle: `BACKLOG/E1-F2-customer.md`. |
| Reaktivierung | Neuregistrierung mit E-Mail eines gelöschten Accounts. Gleicher Datensatz (gleiche ID), alle Daten inkl. Passwort überschrieben, Löschzeitpunkt entfernt, Account unbestätigt, neue Bestätigungs-E-Mail. Quelle: `BACKLOG/E1-F2-customer.md`. |
| Problem Details | Fehlerformat aller API-Fehler: `application/problem+json` nach RFC 9457. Felder `type` (stabil), `title`, `status`; Feldfehler in `violations`. Quelle: `BACKLOG/E1-F2-customer.md`. |
| Ausstehende E-Mail | Neue E-Mail nach Änderung per `PATCH /api/v1/me`, gemerkt bis zur Bestätigung. Alte E-Mail bleibt bis dahin gültig, Login bleibt aktiv. Bestätigung über denselben Link/dieselbe Route wie bei der Registrierung → neue E-Mail überschreibt alte. Quelle: `BACKLOG/E1-F2-customer.md`. |
