---
id: E2-F5b
titel: Customer-Web „Mein Konto“ (Profil, E-Mail, Passwort, Konto löschen)
epic: E2
status: promptready
voraussetzungen:
  - E2-F5a
  - E1-F2
---

# E2-F5b: Customer-Web „Mein Konto“

Teil 2 von 3 der aufgeteilten Story E2-F5. Setzt Login und Entkopplung aus `E2-F5a-customer-web-auth.md` voraus.

## User Story
Als angemeldeter Customer will ich mein Profil, meine E-Mail und mein Passwort im Web ändern und mein Konto löschen. Nutzen: Kontoverwaltung ohne API-Client.

## Aufgaben

### 1. Seiten unter `/konto`
- [ ] Profil anzeigen (Anrede, Vorname, Nachname, Geburtstag, E-Mail, ggf. ausstehende E-Mail)
- [ ] Profil ändern (Service `ProfileUpdater`, Verhalten wie `PATCH /api/v1/me`)
- [ ] E-Mail-Änderung wie API: neue E-Mail wird per Bestätigungsmail bestätigt (Glossar „Ausstehende E-Mail“); alte E-Mail gilt bis dahin; Limit der E-Mail-Änderungen wie API → Hinweis im Formular
- [ ] Passwort ändern (aktuelles + neues Passwort, Service wie `PUT /api/v1/me/password`)
- [ ] Konto löschen: Formular mit Passwort-Eingabe + Checkbox „Ich will mein Konto löschen“, CSRF; Verhalten wie `DELETE /api/v1/me` (Soft Delete)
- [ ] Nach Löschen: Logout, Redirect `/`, Flash „Konto gelöscht“

### 2. Security und Layout
- [ ] `access_control`: `^/konto` nur angemeldet (Regel aus F5a nutzen)
- [ ] Zugriff nur auf eigenes Konto (angemeldeter Customer, keine ID im Pfad)
- [ ] Header-Link „Mein Konto“ (Ergänzung zu F5a)
- [ ] Meldungen und Texte deutsch in Twig

### 3. Tests
- [ ] WebTestCase: Profil anzeigen/ändern, Validierungsfehler
- [ ] E-Mail ändern → Bestätigungsmail (Mailer-Test) → Bestätigung → neue E-Mail aktiv
- [ ] Passwort ändern: ok, falsches aktuelles Passwort abgelehnt
- [ ] Konto löschen: falsches Passwort abgelehnt; ok → ausgeloggt, Flash, Login danach nicht möglich
- [ ] Zugriff ohne Login → Redirect Login
- [ ] Codeception-Acceptance (WebDriver): Login → Profil ändern → Konto löschen
- [ ] Bestehende Tests grün

## Akzeptanzkriterien
- Profil anzeigen und ändern funktioniert wie `PATCH /api/v1/me`.
- E-Mail-Änderung erfordert Bestätigung der neuen Adresse; alte E-Mail gilt bis dahin.
- Passwort ändern mit aktuellem Passwort funktioniert wie API.
- Konto löschen nur mit Passwort + Checkbox; danach Logout, Redirect `/`, Flash.
- `/konto` ohne Login nicht erreichbar (Redirect auf Login).
- Keine Rollen, keine neue Komponente außerhalb Tech-Stack.
- `composer test`, `composer stan`, `composer cs`, `lint:container`, `lint:twig` grün.

## Entscheidungen
- Aufteilung → B (User: „machs in 3 (B)“)
- E-Mail-Änderung im Web → wie API (neue E-Mail erneut bestätigen) → Empfehlung PO, vom User nicht beantwortet
- Konto löschen → Passwort-Eingabe + Checkbox; danach Logout, Redirect `/`, Flash → Empfehlung PO, vom User nicht beantwortet

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

## Developer-Prompt
```text
ZIEL
Mein Konto im Web unter /konto: Profil, E-Mail-Änderung, Passwort, Konto löschen; nutzt die in E2-F5a entkoppelten Services (Eingabeobjekte, Domänen-Exceptions).

VORAB / RISIKEN
- E2-F5a muss umgesetzt sein (Login, Entkopplung ProfileUpdater).
- Domänen-Exceptions (Limit E-Mail-Änderungen, E-Mail vergeben) im Controller auf Formularfehler/Flash mappen, nicht auf HTTP-Exceptions.
- Konto löschen: Passwort prüfen, Session invalidieren/Token löschen, Remember-me-Cookie entfällt mit Logout.

VORGABEN
- Symfony Form + CSRF, Texte deutsch in Twig, Bootstrap 5.
- Keine ID im Pfad; immer der angemeldete Customer.

ABLAUF
Skill `feature-umsetzen`.
```
