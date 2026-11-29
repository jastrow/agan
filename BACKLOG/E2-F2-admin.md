---
id: E2-F2
titel: Admin-Weboberfläche (Layout, Login, Waren-CRUD)
epic: E2
status: mergerequest
voraussetzungen:
  - E2-F1
  - E1-F4
  - E1-F5b
  - E1-F5c
---

# E2-F2: Admin-Weboberfläche (Layout, Login, Waren-CRUD)

## User Story
Als Admin will ich mich im Web einloggen und Waren auflisten, anlegen, bearbeiten und löschen. Nutzen: Warenpflege ohne API-Client. Basis-Layout dient auch E2-F3 (Shop).

## Umsetzung abschnittsweise
Reihenfolge: A Layout → B1 Entkopplung → B2 Security/Login → B3 Waren-Seiten. Jeder Abschnitt einzeln testbar.

## Aufgaben

### A. Basis-Layout (auf E2-F1)
- [ ] `base.html.twig`: Bootstrap-Navbar, Link Shop (`/`, heute Platzhalter aus E2-F1, feste URL), Link Admin (`/admin/waren`), leerer Block `navbar_rechts`
- [ ] Kein Warenkorb-Link/Badge (kommt in E2-F3), kein Customer-Login-Link, kein „Zur Kasse“
- [ ] Flash-Bereich `<div id="flash-meldungen">` (Bootstrap-Alerts, Typen success/warning/danger), Partial `_flash_meldung.html.twig`
- [ ] Kein `is_granted`/`app.user` in `base.html.twig`
- [ ] Session-Regel: Flash und `csrf_token()` starten auf öffentlichen Seiten keine Session
  - [ ] Twig-Funktion `flash_meldungen()` (Twig-Extension): ohne vorhandene Session `[]`, sonst Flash-Bag leeren; nie `app.flashes` direkt
  - [ ] Twig-Funktion `ware_reserviert(Ware)`: `Ware::isGesperrt(jetzt)` via `ClockInterface`
  - [ ] Session-Prüfung: Haupt-Request `hasPreviousSession()` oder Session gestartet
- [ ] Preisformat: Twig-Filter `preis` (Twig-Extension), Cent → „1.234,56 €“ per `number_format` ganzzahlig, negativ mit „-“ (kein symfony/intl, kein neues Paket)
- [ ] Formular-Theme Bootstrap 5 (`form_themes: bootstrap_5_layout.html.twig`)
- [ ] Admin-Layout `admin/layout.html.twig` (erbt `base`): `navbar_rechts` mit Logout (POST-Form, CSRF `logout`, `data-controller="csrf-protection"`, Button „Abmelden“)
- [ ] Alle Texte deutsch

### B1. Entkopplung `WarePflege`
- [ ] Neutrales Eingabeobjekt `App\Ware\Pflege\WareEingabe` (final readonly: `versionId`, `farbeId`, `Zustand`, `preis` in Cent, `beschreibung`, `list<EigenschaftswertEingabe>`); ohne `revision`, ohne Validator-Annotationen
- [ ] `App\Ware\Pflege\EigenschaftswertEingabe` (final readonly: `eigenschaftId`, `int|string $wert`)
- [ ] `WarePflege::anlegen(WareEingabe)`, `aendern(Ware, WareEingabe, int $revision)`; `loeschen(Ware)` unverändert
- [ ] API-`WareRequest::zuEingabe()` bildet auf `WareEingabe` ab; API-`WareController` übergibt Revision separat; Web-Form bildet ebenso ab
- [ ] `App\Api\Problem\Feldfehler` → `App\Ware\Feldfehler` (verschieben); in `EigenschaftPflege`, `ModellPflege`, `VersionPflege`, `Referenzen` nur Import ändern; `App\Api\Problem\Violations` bleibt
- [ ] `WareGesperrt`, `WareVerkauft`: `\DomainException` ohne API-Problem-Interfaces; `WareGesperrt` behält `lockedUntil` und Meldungstexte
- [ ] Mapping auf Problem Details global im `ProblemDetailsExceptionListener` (WareVerkauft kommt auch aus Warenkorb/Bestellung): `WareGesperrt` → `ProblemType::WareGesperrt` mit `detail`, `WareVerkauft` → `ProblemType::WareVerkauft`; Body unverändert (type, title, status, detail)
- [ ] `OptimisticLockException` bleibt Doctrine-Exception, Web fängt sie direkt
- [ ] Referenz-/Feldfehler weiter als `ValidationFailedException` mit Pfaden (`versionId`, `farbeId`, `eigenschaftswerte[n].wert`, `.eigenschaftId`); Web mappt Pfade auf Formularfelder
- [ ] `WareNichtGefunden`, `WarenkorbVoll`, Bestellungs-Exceptions bleiben unverändert
- [ ] API-Verhalten unverändert; bestehende API-Tests grün

### B2. Security und Login
- [ ] Firewall `admin` (Pattern `^/admin(/|$)`), VOR `main`, nach API-Firewalls; `lazy`, Session, Provider `admin`, `user_checker` `App\Security\AdminChecker`
- [ ] `form_login` (`login_path`/`check_path` `admin_login`, `default_target_path` `admin_waren_liste`), `_username`/`_password`, CSRF `enable_csrf` Token-ID `authenticate`
- [ ] `logout` Pfad `/admin/logout` (nur POST, Route ohne Controller), `enable_csrf` Token-ID `logout`, Ziel `admin_login`
- [ ] `login_throttling` 5 / 15 min wie API; kein `remember_me`, kein `entry_point` nötig
- [ ] Kollidiert nicht mit `^/api/v1/admin` (Anker `^`)
- [ ] `when@test`: `login_throttling.cache_pool: app.test.rate_limiter_storage` auch für `admin`
- [ ] Token-IDs `authenticate`, `logout` stateless (Flex-Standard aus E2-F1 prüfen, ggf. ergänzen)
- [ ] `access_control`: `^/admin/login$` `PUBLIC_ACCESS`, `^/admin(/|$)` `IS_AUTHENTICATED_FULLY`; beide VOR der letzten Regel `^/api` (bestehender `SecurityConfigurationTest`); keine Rollen
- [ ] Kommentar an Firewall `main` aktualisieren
- [ ] `LoginFehlermeldung` (Helfer): Drosselung („Zu viele fehlgeschlagene Anmeldeversuche. Bitte in N Minuten erneut versuchen.“), CSRF („Das Formular ist abgelaufen. Bitte erneut anmelden.“), sonst „Benutzername oder Passwort ist falsch.“ (unbekannter Nutzer und falsches Passwort gleiche Meldung)
- [ ] `GET/POST /admin/login` (`LoginController`): eingeloggt → Redirect `admin_waren_liste`; Formular Benutzername + Passwort, Fehlermeldung deutsch
- [ ] Logout per POST + CSRF beendet die ganze Session (auch Gast-Warenkorb) – bewusst; GET → 405
- [ ] Nach Login Redirect `/admin/waren`; Logout Redirect `/admin/login`

### B3. Admin-Waren-Seiten
Web-Controller (`App\Controller\Web\Admin\WareController`, Präfix `/admin/waren`, Routenname `admin_waren_`, `id` als UUID) rufen `WarePflege` und Lese-Services direkt, kein HTTP-Umweg. Templates erben `admin/layout.html.twig`.

**Liste** `GET /admin/waren`
- [ ] Tabelle (Bootstrap): Hersteller/Modell/Version, Farbe, Zustand (Label), Preis (`|preis`), Status-Badges verkauft / gesperrt (`ware_reserviert`) / gelöscht
- [ ] Daten via `WareRepository::findeSeite` (Sortierung fix `eingestelltAm` absteigend); Pagination 20 pro Seite (Helfer `Seitenwahl`, `?page`, Bereich 1..1000, Partial `_pagination.html.twig`); Link „Neue Ware“
- [ ] Standard: nicht gelöschte Waren. Schalter „Nur gelöschte anzeigen“ (`?geloescht=1`): ausschließlich gelöschte (Semantik `findeSeite`); Pagination behält `geloescht`
- [ ] Zeilen gelöschter oder verkaufter Waren ohne Aktionen Bearbeiten/Löschen
- [ ] Löschen je Zeile per Bootstrap-Modal mit POST-Form + hidden `_csrf_token` (`csrf_token('ware_loeschen')`, `data-controller="csrf-protection"`)

**Anlegen** `GET/POST /admin/waren/neu`
- [ ] Ohne `?version=<id>` (oder ungültig/unbekannt/gelöscht): Versionswahl als GET-Formular (Select, Button „Weiter“, ohne JS); unbekannte Version → Hinweis „Version unbekannt oder gelöscht.“ (200)
- [ ] Mit gültiger Version: Formular `WareType` mit Eigenschaftsfeldern der aktiven Eigenschaften des Warentyps der Version
- [ ] Neues Repository-Lesen: `VersionRepository::findeAuswahl()` (aktive Kette Hersteller/Modell/Version, ohne N+1, Label „Hersteller Modell Version“); `StammdatenAbfrageTrait::findeAlleAktiv()` für Farben
- [ ] Erfolg: Flash „Ware angelegt.“ + 303 auf Liste

**Bearbeiten** `GET/POST /admin/waren/{id}/bearbeiten`
- [ ] Nicht aktiv / unbekannt / gelöscht → 404
- [ ] Verkauft → Flash warning „Verkaufte Waren können nicht geändert werden.“ + 303 auf Liste
- [ ] Formular `WareType`, `revision` hidden; Version fix (nur Web-Entscheidung; `WarePflege::aendern` erlaubt Versionswechsel, API unverändert): Feld disabled/nicht gemappt, Controller setzt `versionId` auf aktuelle Version der Ware
- [ ] Eigenschaften = aktive des Warentyps ∪ Eigenschaften mit vorhandenem Wert (auch gelöschte); Farben = aktive + aktuelle (auch gelöschte); Eigenschaftswerte immer vollständig senden (`ersetzeEigenschaftswerte`)
- [ ] Erfolg: Flash „Ware gespeichert.“ + 303 auf Liste

**Löschen** `POST /admin/waren/{id}/loeschen`
- [ ] CSRF (`ware_loeschen`) ungültig → 403; nicht aktiv → 404
- [ ] Erfolg Flash „Ware gelöscht.“ (Soft-Delete); verkauft/gesperrt → Flash danger deutsch; 303 auf Liste

**Formular** `WareType` mit `WareFormular` (mutables Form-Modell, Validierung) und `WareFormFehler` (Pfad-Mapping)
- [ ] Felder: Version (Anzeige), Farbe, Zustand (Enum, 5 Stufen, Label), Preis in EUR (`MoneyType` EUR, divisor 100, input integer → Cent), Beschreibung (Pflicht, max. 5000), Eigenschaftswerte je Warentyp (Ganzzahl `IntegerType` mit Range, Text `TextType` max. 255; Pflicht bei Pflicht-Eigenschaft, z. B. Speicher bei Smartphone)
- [ ] Preisregeln wie `WareRequest` (≥ 0, ≤ `Ware::PREIS_MAX`)
- [ ] Eingebaute Meldungen deutsch: CSRF ungültig, `invalid_message` je Feld
- [ ] Fehler am Feld; Response 422 (`render()` mit `FormInterface`)
- [ ] `WareFormFehler`: `versionId` → Version; `farbeId`/`zustand`/`preis`/`beschreibung` → gleichnamig; `eigenschaftswerte[n].wert|eigenschaftId` → Feld der Eigenschaft (per UUID); Rest → Formular-Root
- [ ] Fachliche Exceptions gezielt abfangen (sonst 500): `ValidationFailedException`, `GeloeschtesStammdatum` → Feldzuordnung; `WareGesperrt` → Fehler am Preis (deutsch, mit Sperrzeit, „Preis kann nicht geändert werden“); `WareVerkauft` → „Verkaufte Waren können nicht geändert werden.“; `OptimisticLockException` → „Die Ware wurde zwischenzeitlich geändert. Bitte das Formular neu laden.“ + Link „Neu laden“; alle 422
- [ ] Nach `ValidationFailedException` aus `aendern()` im selben Request nicht flushen
- [ ] Stammdatenpflege (Hersteller, Modell, Version, Farbe, Eigenschaften) nicht enthalten; weiter über Admin-API
- [ ] CSRF-Token-ID `ware_loeschen` in `csrf.yaml` `stateless_token_ids`

### E. Tests (je Abschnitt zusammen mit der Umsetzung, Red/Green)
- [ ] A: Preisfilter (Unit: 0 → „0,00 €“, 123456 → „1.234,56 €“, 100 → „1,00 €“, -5 → „-0,05 €“)
- [ ] A: `flash_meldungen()` ohne Session leer und startet keine Session; Layout rendert Navbar (Links Shop, Admin), Flash-Container; kein „Zur Kasse“, kein Customer-Login
- [ ] A: bestehender `StartseiteTest` grün (`/` setzt kein Session-Cookie)
- [ ] B1: Unit `ProblemDetailsExceptionListener`: `WareVerkauft` → 409 `ware-verkauft`, `WareGesperrt` → 409 `ware-gesperrt` mit `detail`; Unit `WareRequest::zuEingabe` (Felder, Reihenfolge Eigenschaftswerte)
- [ ] B1: Architekturtest: `WarePflege`, `Referenzen`, `WareEingabe`, `EigenschaftswertEingabe`, `Feldfehler`, `WareGesperrt`, `WareVerkauft` ohne `App\Api`-Referenz im Quelltext und ohne API-Interface
- [ ] B1: bestehende API-Tests grün (Admin-`WareApiTest`, `WarenkorbApiTest::testAddingSoldWareReturns409WareVerkauft`, `BestellungApiTest`); `WarePflegeSperreTest` auf neue Signatur angepasst; `FeldfehlerTest` verschoben
- [ ] B2: Unit `LoginFehlermeldung`; `FirewallMapTest` erweitert (`/admin/login`, `/admin`, `/admin/waren/x` → admin; `/administration` → main; `/api/v1/admin/me` → api_admin; `/` → main)
- [ ] B2: Login ok / falsch / unbekannter Benutzer (gleiche Meldung) / Throttling (6. Versuch gedrosselt) / Logout per POST, GET → 405 (Tests: Formular erst per GET laden, dann `submitForm`, wegen stateless CSRF)
- [ ] B2: `/admin/waren` ohne Login → Redirect `/admin/login`; Customer-Session und Admin-JWT geben keinen Zugriff auf `/admin`; Admin-Web-Session auf `/api/v1/admin/me` → `401`
- [ ] B3: Liste (Standard ohne gelöschte, `?geloescht=1` nur gelöschte, Status-Badges, Zeilen gelöschter/verkaufter ohne Aktionen, Pagination 21 → 2 Seiten)
- [ ] B3: Anlegen (ohne Version nur Versionswahl, mit Version Eigenschaftsfelder, Preis „19.99“ → 1999 Cent, Pflicht-Eigenschaft fehlt → 422 am Feld, ungültig → 422)
- [ ] B3: Bearbeiten (Version bleibt, gesperrt Preisänderung 422, verkauft nicht änderbar, Revisionskonflikt ohne Überschreibung, gelöschte Ware 404)
- [ ] B3: Löschen (mit CSRF Soft-Delete, ohne Token 403, fremde Origin 403, gesperrt/verkauft abgelehnt, gelöschte 404)
- [ ] B3: Unit `Seitenwahl`, `WareFormular`, `WareFormFehler`; Integration `VersionRepository::findeAuswahl` (nur aktive Kette, ohne Lazy-Loading), `findeAlleAktiv` Farben
- [ ] Gesamt: `/api` setzt kein Session-Cookie; `/api/v1/admin/*` ohne JWT weiter `401`; bestehende Tests grün

## Akzeptanzkriterien
- `/admin/login` erreichbar; richtige Zugangsdaten → Redirect `/admin/waren`; falsche → Fehlermeldung deutsch (gleiche Meldung bei unbekanntem Benutzer).
- `/admin/*` (außer Login) ohne Login → Redirect `/admin/login`; Customer-Session und JWT geben keinen Zugriff.
- Nach 5 Fehlversuchen in 15 min Login gedrosselt, Meldung deutsch.
- Logout nur per POST mit CSRF.
- Admin kann Ware anlegen (Version zuerst wählen), bearbeiten (Version fix), löschen (Soft-Delete); Löschen nur per POST mit gültigem CSRF-Token.
- Gesperrte Ware: Preisänderung und Löschen abgelehnt, deutsche Meldung. Verkaufte Ware: nicht änderbar/löschbar. Revisionskonflikt: Meldung, keine Überschreibung.
- Validierungsfehler am Feld, Response 422; keine 500 bei fachlichen Fehlern.
- Admin-Liste zeigt Status verkauft/gesperrt/gelöscht, blendet gelöschte standardmäßig aus, Schalter zeigt nur gelöschte, paginiert.
- `WarePflege`/`Referenzen` hängen nicht von `App\Api` ab; API-Verhalten und API-Tests unverändert.
- `/api/v1/admin/*` bleibt von Firewall `admin` unberührt (JWT, stateless, `401` ohne JWT).
- Keine Rollen, keine `role_hierarchy`; Firewall `admin` vor `main`; `access_control`-Regeln für `/admin` vor `^/api`.
- Layout: Navbar mit Shop- und Admin-Link, Flash-Bereich; kein toter Link; `/` setzt weiter kein Session-Cookie.
- Beträge als „1.234,56 €“; Texte deutsch; kein jQuery, kein neues Paket, keine Migration.
- `/api` stateless, kein Session-Cookie.
- `composer test`, `composer stan`, `composer cs`, `lint:container`, `lint:twig`: grün.

## Entscheidungen
- Zuschnitt? → E2-F2 Layout + Admin; Shop und Warenkorb in E2-F3 (User 2026-11-29); Installation in E2-F1
- Layout-Schnitt? → E2-F2: Navbar (Shop, Admin), Flash, Filter `preis`, Form-Theme, Admin-Layout mit Logout; E2-F3 ergänzt Warenkorb-Link + Badge und ersetzt Platzhalter-Startseite
- Entkopplung `WarePflege`? → neutrales `WareEingabe`, `aendern(Ware, WareEingabe, int $revision)`; API-`WareRequest` und Web-Form bilden darauf ab. Verworfen: Form direkt auf `WareRequest`
- `Feldfehler`? → nach `App\Ware\Feldfehler`; in Eigenschaft-/Modell-/VersionPflege nur Import-Änderung
- Mapping `WareGesperrt`/`WareVerkauft`? → global im `ProblemDetailsExceptionListener`
- Web-Controller? → rufen Services direkt, kein HTTP-Umweg; fachliche Exceptions gezielt abfangen
- Admin-Firewall? → eigene `admin`, Session, Provider `admin` (Env), `AdminChecker`, Throttling 5 / 15 min, kein `remember_me`, keine Rollen
- Logout? → POST + CSRF, beendet ganze Session (auch Gast-Warenkorb), bewusst
- Session-Regel? → Flash/`csrf_token()` starten auf öffentlichen Seiten keine Session; Token-IDs stateless (`ware_loeschen`, `authenticate`, `logout`)
- Dynamische Eigenschaften? → Anlegen: Version per GET-Formular „Weiter“ ohne JS; Bearbeiten: Version fix
- Eigenschaften/Farben beim Bearbeiten? → Eigenschaften aktive ∪ vorhandene Werte; Farben aktive + aktuelle
- Preis im Formular? → EUR per `MoneyType` (divisor 100), intern Cent
- Gelöschte Waren in Admin-Liste? → ausgeblendet; Schalter „Nur gelöschte anzeigen“ (Semantik `findeSeite`), gelöschte nicht bearbeitbar
- Löschen? → POST + CSRF + Bootstrap-Modal (ohne JS nicht möglich, akzeptiert)
- Stammdatenpflege im Web? → nein, später; Admin nutzt Admin-API
- Preisformat? → Twig-Filter `preis` mit `number_format`, kein `symfony/intl`
- `?page=abc`? → 400 akzeptiert
- Customer-Web-Login, Registrierung, Bestellseiten? → nicht hier (Später, siehe `E2-F1-frontend-setup.md`)
- jQuery / Bootstrap-Icons? → nein; Text-Buttons

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

## Developer-Prompt
```text
ZIEL
Admin-Weboberfläche auf E2-F1: Basis-Layout, Admin-Login (Firewall admin), Waren-CRUD. Layout wird von E2-F3 (Shop) weiterverwendet.

VORAB / RISIKEN
- Reihenfolge A, B1, B2, B3; je Abschnitt Tests (E), Red/Green.
- B1 zuerst: WarePflege entkoppeln; API-Tests unverändert grün (Feldfehler nur Import-Änderung in Eigenschaft-/Modell-/VersionPflege).
- Session-Regel: nie app.flashes; flash_meldungen() ohne Session leer; alle csrf_token()-IDs stateless; `/` darf ohne Aktion kein Session-Cookie setzen (StartseiteTest).
- access_control: Admin-Regeln VOR letzter Regel ^/api (SecurityConfigurationTest).
- 422 nur über render() mit FormInterface. Stateless-CSRF in Tests: erst GET, dann submitForm; Negativtests mit fremder Origin/ohne Token.
- Admin-Liste: findeSeite(geloescht=true) zeigt NUR gelöschte.
- strict_variables im Test: alle Twig-Variablen übergeben.

VORGABEN
- Symfony-Standard bevorzugen (Form, CSRF, Security); kein jQuery, kein neues Paket, keine Migration, kein symfony/translation.
- Web-Controller dünn, Logik in vorhandenen Services.
- Keine Rollen.

ABLAUF
Skill `feature-umsetzen`.
```
