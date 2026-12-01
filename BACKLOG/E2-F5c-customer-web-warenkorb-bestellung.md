---
id: E2-F5c
titel: Customer-Web Warenkorb und Bestellung (inkl. Übernahme beim Login)
epic: E2
status: mergerequest
voraussetzungen:
  - E2-F5a
  - E1-F8
  - E1-F9
  - E1-F15
  - E2-F3
  - E2-F4
---

# E2-F5c: Customer-Web Warenkorb und Bestellung

Teil 3 von 3 der aufgeteilten Story E2-F5. Setzt Login aus `E2-F5a-customer-web-auth.md` voraus.

## User Story
Als angemeldeter Customer will ich im Web meinen Warenkorb nutzen und bestellen. Nutzen: Kaufprozess ohne API-Client; Gast-Warenkorb geht beim Login nicht verloren.

## Ist-Stand
- Login-Listener `WarenkorbUebernahmeBeimLogin` (E1-F8) existiert und greift auf Firewall `main`; Flash-Anzeige liegt in F5a.
- Gast-Warenkorb (E2-F3) und Gast-Bestellung (E2-F4) im Web vorhanden.
- API: DB-Warenkorb `/api/v1/me/warenkoerbe…` (E1-F15), Bestellung `/api/v1/me/bestellungen…`.
- Domänen-Exceptions in `App\Warenkorb`/`App\Bestellung` implementieren API-Problem-Typen; E2-F4 fängt bereits die konkreten Exceptions im Web.

## Aufgaben

### 1. Customer-Warenkorb im Web
- [ ] Bestehende Warenkorb-Seiten (E2-F3) nutzen bei angemeldetem Customer den DB-Warenkorb (Services E1-F8/E1-F15) statt der Session
- [ ] UI zeigt genau einen aktiven Warenkorb (kein Listen-/Mehrfach-Warenkorb-UI); wird beim ersten Hinzufügen angelegt
- [ ] Hinzufügen, Entfernen, Leeren, Tauschen, Header-Badge wie Gast (E2-F3)
- [ ] Übernahme Gast → DB beim Login: Verhalten gemäß E1-F8, Listener `WarenkorbUebernahmeBeimLogin` unverändert; Anzeige Flash `warenkorb_uebernahme_abgelehnt` (aus F5a) prüfen
- [ ] Ablehnungs-Hinweis (`templates/_warenkorb_ablehnungen.html.twig`) nennt Ware als „Hersteller Modell Version“ + Grund; Fallback „Eine Ware“, wenn Ware nicht gefunden (Minor aus E2-F5a)
- [ ] Neuer Login-Listener (Firewall `main`): laufende Gast-Bestellung der Session beim Web-Login abbrechen, Waren freigeben

### 2. Customer-Bestellung im Web
- [ ] Quellen-Schnittstellen `WarenkorbQuelle` / `BestellQuelle` mit Gast- und Customer-Implementierung; Auswahl über angemeldeten User; Routen/Templates unverändert
- [ ] Bestell-Seiten (E2-F4: Start mit Sperre, Übersicht, Abschließen, Abbrechen, Bestätigung) für angemeldeten Customer mit DB-Warenkorb (Services E1-F9, wie `/api/v1/me/bestellungen…`)
- [ ] Warenkorb-Sperre bei laufender Bestellung gilt im Web auch für Customer; API unverändert
- [ ] Start bei laufender eigener Bestellung (Web) → Weiterleitung auf Übersicht, kein Neustart
- [ ] Drossellimit Bestellung je Customer geteilt zwischen Web und API (Schlüssel `customer:<id>`); Gast-IP-Limit gilt nur für Gast
- [ ] Kein Voter: Web-Routen enthalten keine Warenkorb-/Bestell-IDs; Daten nur über angemeldeten Customer
- [ ] Domänen-Exceptions im Controller auf Flash/Fehlerseiten mappen (keine API-Problem-Typen im Web)

### 3. Security
- [ ] `access_control`: Customer-Bestellpfade nur angemeldet, falls nicht bereits für Gast offen; Gast-Pfade bleiben öffentlich

### 4. Tests
- [ ] WebTestCase: Customer legt Ware in DB-Warenkorb, entfernt, leert, tauscht
- [ ] Login übernimmt Gast-Warenkorb; abgelehnte Ware → Flash sichtbar, nennt Ware (Hersteller Modell Version), Fallback „Eine Ware“
- [ ] Customer bestellt: Start, Abschließen, Abbrechen; Sperre gesetzt
- [ ] Start bei laufender eigener Bestellung → Übersicht, kein Neustart
- [ ] Gast startet Bestellung, meldet sich an → Gast-Bestellung abgebrochen, Waren freigegeben
- [ ] Aktionen auf fremde Daten ohne Wirkung (Hinweis bzw. 303), Daten des anderen Customers unverändert
- [ ] Drossellimit je Customer geteilt Web/API
- [ ] Codeception-Acceptance (WebDriver): Gast-Warenkorb → Login → Bestellung abschließen
- [ ] Bestehende Tests (inkl. Gast-Flows) grün

## Akzeptanzkriterien
- Angemeldeter Customer nutzt DB-Warenkorb in denselben Seiten wie Gast (hinzufügen, entfernen, leeren, tauschen).
- Login übernimmt Gast-Warenkorb; abgelehnte Waren als Flash sichtbar.
- Angemeldeter Customer kann bestellen (Start, Abschließen, Abbrechen); Sperre wie E1-F9.
- Zugriff nur auf eigene Daten: kein Voter, keine IDs in Web-Routen; Aktionen auf fremde Daten ohne Wirkung.
- Ablehnungs-Hinweis nach Login nennt Ware (Hersteller Modell Version; Fallback „Eine Ware“).
- Gast-Bestellung der Session wird beim Web-Login abgebrochen, Waren freigegeben.
- Warenkorb-Sperre bei laufender Bestellung gilt im Web auch für Customer; Start bei laufender eigener Bestellung → Übersicht.
- Drossellimit Bestellung je Customer (`customer:<id>`) geteilt Web/API; Gast-IP-Limit nur für Gäste.
- Gast-Flows unverändert.
- Keine Rollen, keine neue Komponente außerhalb Tech-Stack.
- `composer test`, `composer stan`, `composer cs`, `lint:container`, `lint:twig` grün.

## Nicht in dieser Story
- Bestellhistorie „Meine Bestellungen“: API hat keinen Listen-Endpunkt → Folgestory (API-Liste + Web-Seite), später anlegen.

## Entscheidungen
- Aufteilung → B (User: „machs in 3 (B)“)
- Customer-Warenkorb im Web → ein aktiver Warenkorb in UI; Übernahme gemäß E1-F8 → Empfehlung PO, vom User nicht beantwortet
- Bestellhistorie → Folgestory, später anlegen (User: „folgestory“)
- Customer-Web-Bestellung → in dieser Story (E2-F4)
- Voter? → Nein. Web-Routen ohne Warenkorb-/Bestell-IDs, Daten nur über angemeldeten Customer; Tests prüfen Wirkungslosigkeit statt 403/404 (User 2026-12-01)
- Ablehnungs-Hinweis nach Login → nennt Ware (Hersteller Modell Version; Fallback „Eine Ware“) (User 2026-12-01)
- Gast startet Bestellung und meldet sich an → Gast-Bestellung wird beim Web-Login abgebrochen, Waren freigegeben; zusätzlicher Login-Listener Firewall `main`, `WarenkorbUebernahmeBeimLogin` unverändert (User 2026-12-01)
- A1 Warenkorb-Sperre bei laufender Bestellung gilt im Web auch für Customer; API unverändert → Empfehlung Architekt, vom User nicht beantwortet
- A2 Start bei laufender eigener Bestellung im Web → Übersicht, kein Neustart (API bricht ab und startet neu) → Empfehlung Architekt, vom User nicht beantwortet
- A3 Customer-Drossellimit Bestellung geteilt Web/API (Schlüssel `customer:<id>`); Gast-IP-Limit nur für Gäste → Empfehlung Architekt, vom User nicht beantwortet
- Technik → Quellen-Schnittstellen `WarenkorbQuelle`/`BestellQuelle` mit Gast-/Customer-Implementierung, Auswahl über angemeldeten User; Routen/Templates unverändert → Empfehlung Architekt, vom User nicht beantwortet

## Offene Minor-Befunde aus Review (unerledigt)
Review 2026-12-01, Urteil: freigegeben. Minors unerledigt.
- [ ] Performance: `CustomerBestellQuelle::laeuft()` (`src/Web/Bestellung/CustomerBestellQuelle.php:40-43`) ruft `lage()` → 2 Abfragen (`findLaufendeIdFuerCustomer` + `findMitPositionenUndWaren` mit Joins). `bestellung_laeuft()` (`src/Twig/WarenkorbFunktionen.php:30`) läuft bei jedem Customer-Seitenaufruf, teils mehrfach → leichte Abfrage oder Request-Cache
- [ ] Performance/Lesbarkeit: `WarenkorbAktionen.php:91-92, 163-171` liest `wareIds()` doppelt (`alternativen()`, `tauschen()`) → einmal lesen + `in_array`
- [ ] Duplizierung: Bezeichnung „Hersteller Modell Version“ an 4 Stellen (`LayoutFunktionen.php:104-107`, `BestellAktionen.php:183`, `Bestaetigung.php:33`, Admin `WareController.php:224`) → `Ware::bezeichnung()`. `warenkorbAblehnungen()` lang, UUID doppelt geparst
- [ ] TOCTOU: Sperrprüfung `laeuft()` ohne Lock vor Warenkorb-Änderung (`WarenkorbAktionen.php:68/78/92`), nur Konsistenz → dokumentieren oder später `findOderLegeAnGesperrt`
- [ ] Test: `testCustomerUndApiTeilenStartLimit` (`CustomerBestellungWebTest.php:277`) belegt API-Seite nicht → Kreuztest oder Unit-Test `customer:<uuid>`
- [ ] Test: Abschluss-Drosselung Customer im Web (`BestellAktionen.php:104`) ohne Test
- [ ] UX: Gast-Bestellung wird beim Login still abgebrochen (`GastBestellungBeimLoginAbbrechen.php:41-55`) → Info-Flash vorgeschlagen („Deine laufende Bestellung wurde beim Anmelden abgebrochen; die Waren liegen in deinem Warenkorb.“). User-Entscheidung offen
- [ ] Text: `_warenkorb_ablehnungen.html.twig:7` siezt, Kundenbereich duzt (vorbestehend, auch `web/warenkorb/_inhalt.html.twig:43`); optional Bezeichnung als `<strong>`
- [ ] Konsistenz (vertretbar, dokumentiert): `vergessen()` No-op beim Customer, `drosselSchluessel(Request)` Parameter beim Customer ungenutzt

Nits (ohne Checkbox):
- `@throws` mit Inline-FQCN in `WarenkorbQuelle.php:24-26`
- Imports unsortiert in `LayoutFunktionen.php`/`WarenkorbFunktionenTest.php`
- `BestellQuelleWahl`: Factory wäre schlanker
- Testhilfe `starten()` mit verstecktem `WareFactory::createOne()`
- `CustomerFremdeDatenWebTest` sofort grün (Mutation optional)

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

## Developer-Prompt
```text
ZIEL
Bestehende Web-Warenkorb- und Bestellseiten (E2-F3/E2-F4) für angemeldete Customer auf DB-Warenkorb und Customer-Bestellung erweitern.

VORAB / RISIKEN
- E2-F5a muss umgesetzt sein (Login auf Firewall `main`).
- Vor Start prüfen, wie WarenkorbService/Bestellservice für Gast (Session) und Customer (DB) getrennt sind; vorhandene Services aus E1-F8/E1-F15/E1-F9 wiederverwenden, keine Logik duplizieren.
- Gast-Flows dürfen sich nicht ändern (Regressionstests).

VORGABEN
- Controller nutzen `WarenkorbQuelle`/`BestellQuelle` (Gast-/Customer-Implementierung, Auswahl über angemeldeten User); konkrete Domänen-Exceptions fangen wie in E2-F4.
- Kein Voter, keine IDs in Web-Routen.
- Keine Mehrfach-Warenkorb-UI.
- Sektionen Entscheidungen A1–A3 beachten.

ABLAUF
Skill `feature-umsetzen`.
```
