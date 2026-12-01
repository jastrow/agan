---
id: E2-F5b
titel: Customer-Web „Mein Konto“ (Profil, E-Mail, Passwort, Konto löschen)
epic: E2
status: mergerequest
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
- [ ] Getrennte Unterseiten: `/konto`, `/konto/profil`, `/konto/email`, `/konto/passwort`, `/konto/loeschen`
- [ ] Anrede deutsch anzeigen via `Salutation::bezeichnung()`
- [ ] E-Mail ändern, Passwort ändern, Konto löschen: aktuelles Passwort erforderlich
- [ ] E-Mail ändern mit gleicher (normalisierter) E-Mail → Feldfehler „Das ist bereits deine E-Mail-Adresse.“, keine Mail, keine Änderung
- [ ] `RegistrierungController::bestaetigen()` (F5a) anpassen: Bestätigungslink E-Mail-Änderung bei angemeldetem Customer → Redirect `/konto`, Flash „Neue E-Mail-Adresse bestätigt“ (mit Test)
- [ ] `CustomerByIdUserProvider::refreshUser()` wirft für gelöschte Customer → andere offene Sessions werden abgemeldet
- [ ] Nach Passwortänderung kein neues REMEMBERME-Cookie ausstellen

### 2. Security und Layout
- [ ] `access_control`: `^/konto` nur angemeldet (Regel aus F5a nutzen), kein `IS_AUTHENTICATED_FULLY`
- [ ] Zugriff nur auf eigenes Konto (angemeldeter Customer, keine ID im Pfad)
- [ ] Header-Link „Mein Konto“ (Ergänzung zu F5a)
- [ ] Meldungen und Texte deutsch in Twig

### 3. Tests
- [ ] WebTestCase: Profil anzeigen/ändern, Validierungsfehler
- [ ] E-Mail ändern → Bestätigungsmail (Mailer-Test) → Bestätigung → neue E-Mail aktiv
- [ ] Passwort ändern: ok, falsches aktuelles Passwort abgelehnt
- [ ] Konto löschen: falsches Passwort abgelehnt; ok → ausgeloggt, Flash, Login danach nicht möglich
- [ ] Zugriff ohne Login → Redirect Login (HTTP-Test `/konto`); nach Login Weiterleitung zurück auf `/konto` (target_path)
- [ ] Gleiche E-Mail beim Ändern → Feldfehler, keine Mail (Mailer-Test)
- [ ] Bestätigungslink E-Mail-Änderung angemeldet → Redirect `/konto` + Flash
- [ ] Gelöschter Customer: zweite Session wird beim nächsten Request abgemeldet
- [ ] Falsches aktuelles Passwort bei E-Mail ändern abgelehnt
- [ ] Codeception-Acceptance (WebDriver): Login → Profil ändern → Konto löschen
- [ ] Bestehende Tests grün

## Akzeptanzkriterien
- Profil anzeigen und ändern funktioniert wie `PATCH /api/v1/me`.
- E-Mail-Änderung erfordert Bestätigung der neuen Adresse; alte E-Mail gilt bis dahin.
- Passwort ändern mit aktuellem Passwort funktioniert wie API.
- Konto löschen nur mit Passwort + Checkbox; danach Logout, Redirect `/`, Flash.
- `/konto` ohne Login nicht erreichbar (Redirect auf Login); nach Login Rückleitung auf `/konto`.
- E-Mail ändern, Passwort ändern, Konto löschen verlangen aktuelles Passwort.
- Gleiche (normalisierte) E-Mail beim Ändern → Feldfehler „Das ist bereits deine E-Mail-Adresse.“, keine Mail.
- Bestätigungslink E-Mail-Änderung bei angemeldetem Customer → Redirect `/konto`, Flash „Neue E-Mail-Adresse bestätigt“.
- Gelöschter Customer: andere offene Sessions werden abgemeldet.
- Nach Passwortänderung kein neues REMEMBERME-Cookie.
- Keine Rollen, keine neue Komponente außerhalb Tech-Stack.
- `composer test`, `composer stan`, `composer cs`, `lint:container`, `lint:twig` grün.

## Entscheidungen
- Aufteilung → B (User: „machs in 3 (B)“)
- E-Mail-Änderung im Web → wie API (neue E-Mail erneut bestätigen) → Empfehlung PO, vom User nicht beantwortet
- Konto löschen → Passwort-Eingabe + Checkbox; danach Logout, Redirect `/`, Flash → Empfehlung PO, vom User nicht beantwortet
- Bestätigungslink E-Mail-Änderung bei angemeldetem Customer → Redirect `/konto` + Flash „Neue E-Mail-Adresse bestätigt“ (Anpassung `RegistrierungController::bestaetigen()`, mit Test) → User (2026-12-01)
- Gleiche (normalisierte) E-Mail beim Ändern → Feldfehler „Das ist bereits deine E-Mail-Adresse.“, keine Mail (Web weicht bewusst vom stillen No-op der API ab) → User (2026-12-01)
- Kein `IS_AUTHENTICATED_FULLY` für `/konto`; E-Mail/Passwort ändern und Konto löschen verlangen aktuelles Passwort (Schutz bei remember_me) → Empfehlung Architekt, vom User nicht beantwortet
- Gelöschter Customer: `refreshUser()` wirft → andere Sessions abgemeldet → Empfehlung Architekt, vom User nicht beantwortet
- Nach Passwortänderung REMEMBERME nicht neu ausstellen (nach Session-Ende neuer Login nötig) → Empfehlung Architekt, vom User nicht beantwortet
- Rate-Limit für Passwortprüfungen unter `/konto` nicht in dieser Story; mögliche eigene Story (API + Web) → Empfehlung Architekt, vom User nicht beantwortet
- Getrennte Unterseiten `/konto`, `/konto/profil`, `/konto/email`, `/konto/passwort`, `/konto/loeschen`; Anrede via `Salutation::bezeichnung()` → Empfehlung Architekt, vom User nicht beantwortet
- Test `/konto` ohne Login per HTTP inkl. Rückleitung (target_path) → Hinweis F5a-Review

## Offene Minor-Befunde aus Review (unerledigt)
Review 2026-12-01. Major „REMEMBERME-Test“ nachgearbeitet.
- [ ] Wartbarkeit: `KontoController.php:64-91` `email()` lang/verschachtelt; Fachregel „gleiche E-Mail“ im Controller; `\assert` auf nullable `ProfileChange::email`
- [ ] Toter Code: `KontoLoeschenController.php:42-43` Fallback `?? redirectToRoute('web_shop')` unerreichbar
- [ ] Duplikat: „gelöscht → UserNotFoundException“ in `CustomerByIdUserProvider` und `CustomerByEmailUserProvider` (uneinheitlicher Exception-Bau)
- [ ] Duplikat: `currentPassword`- und E-Mail-Constraints in Formularen doppelt
- [ ] Limit „3 pro Stunde“ fest codiert (`EmailAendernType.php:25`, `KontoController`) statt aus `rate_limiter.yaml`
- [ ] Passwortprüfung unter `/konto` ungedrosselt (bewusst) → eigene Story (API + Web) empfohlen
- [ ] Test: „andere Sitzung abgemeldet“ ohne Positivkontrolle (`KontoLoeschenTest.php:147-179`, `KontoPasswortTest.php:123-141`)
- [ ] Test: kein CSRF-Negativtest in `KontoEmailTest`
- [ ] Test: echte Zeit in `KontoProfilTest.php:79`
- [ ] Test: Schleife in `KontoLoeschenTest.php:104-120`
- [ ] Test: Limit-Test an ArrayAdapter gekoppelt
- [ ] Test: Grenzfall E-Mail > 254 Zeichen fehlt
- [ ] Design: `konto/loeschen.html.twig:7` Warnung nur `<p>` statt `alert-danger`; Text „Soft Delete“ (Entwicklersprache) vs. Button „endgültig“
- [x] Design: `base.html.twig:27` „Mein Konto“ loser nav-link ohne `ul/li` (erledigt 2026-12-01 (Header-Anpassung))
- [ ] Design: `base.html.twig:27` „Mein Konto“ ohne `aria-current`/aktiven Zustand
- [ ] Design: `uebersicht.html.twig:18` `text-muted` statt `text-body-secondary`
- [ ] Hinweis: `KontoController` bündelt Übersicht/Profil/E-Mail, Passwort/Löschen eigene Controller; Aufteilung nicht dokumentiert
- [ ] Hinweis (kein Befund): angemeldeter Customer B öffnet Bestätigungslink von A → Meldung „Neue E-Mail-Adresse bestätigt“ irritiert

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
- Kleine Anpassung an F5a-Code: `RegistrierungController::bestaetigen()` (Redirect/Flash bei angemeldetem Customer), `CustomerByIdUserProvider::refreshUser()` (gelöscht → Exception).
- Web: gleiche E-Mail → Feldfehler (weicht von API-No-op ab).

ABLAUF
Skill `feature-umsetzen`.
```
