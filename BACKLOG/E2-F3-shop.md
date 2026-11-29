---
id: E2-F3
titel: Shop und Gast-Warenkorb (Liste, Detail, Warenkorb, Tauschen)
epic: E2
status: mergerequest
voraussetzungen:
  - E2-F2
  - E1-F6
  - E1-F8
  - E1-F11
---

# E2-F3: Shop und Gast-Warenkorb (Liste, Detail, Warenkorb, Tauschen)

## User Story
Als Gast will ich Waren ansehen, in den Warenkorb legen, dort entfernen oder gegen eine Variante derselben Version tauschen. Nutzen: Shop ohne API-Client nutzbar.

## Umsetzung abschnittsweise
Reihenfolge: C Shop → D Warenkorb. Basis-Layout, Flash-Bereich, Filter `preis`, Funktion `ware_reserviert` kommen aus E2-F2. Jeder Abschnitt einzeln testbar.

## Aufgaben

### C. Shop (öffentlich)
**Layout-Ergänzung**
- [ ] Navbar-Link Warenkorb + Badge (Anzahl Positionen), Partial `web/_warenkorb_badge.html.twig` (`<span id="warenkorb-badge">`); Link Shop auf `path('web_shop')` umstellen
- [ ] Twig-Funktion `warenkorb_anzahl()`: ohne Session `0` (startet keine Session), sonst `count(SessionWarenkorb::positionen())`
- [ ] Badge per Turbo Stream aktualisierbar (Ziel `warenkorb-badge`)

**Seiten**
- [ ] `GET /` (`web_shop`): Warenliste, ersetzt Platzhalter (Controller + Template der E2-F1-Startseite entfernen); `WareRepository::findeKatalogSeite` (nur unverkaufte, nicht gelöschte Waren; kein Katalog-Service vorhanden); gesperrte (`ware_reserviert`) mit Hinweis „reserviert“
- [ ] Sortierung `WarenSortierung` (`?sort`, Standard `eingestelltAm` absteigend, drei Links), Pagination (Helfer `Seitenwahl` aus E2-F2, Sortierung bleibt erhalten); keine weiteren Filter
- [ ] `GET /waren/{id}` (`web_shop_detail`, UUID): Hersteller, Modell, Version, Farbe, Zustand, Eigenschaftswerte (Name: Wert Einheit), Beschreibung, Preis; unbekannt/verkauft/gelöscht → 404. Abweichung zur API: `GET /api/v1/waren/{id}` liefert verkaufte Ware (200); Web prüft `isVerkauft()` selbst (`findAktivMitDetails` + Prüfung)
- [ ] „In den Warenkorb“: `POST /warenkorb/hinzufuegen/{id}` (`web_warenkorb_hinzufuegen`) mit CSRF (Token-ID `warenkorb`, stateless in `csrf.yaml`, hidden `_csrf_token` mit `data-controller="csrf-protection"`); Button-Partial in Liste und Detail
- [ ] Hinzufügen über `SessionWarenkorb::hinzufuegen`; Ergebnis als Enum `WarenkorbMeldung` (Typ + Text), Logik in `WarenkorbAktionen` (Service)
- [ ] Flash-Fälle: Erfolg „Die Ware liegt jetzt im Warenkorb.“, bereits vorhanden, nicht verfügbar (`WareNichtGefunden`/`WareVerkauft`), Warenkorb voll (50, `WarenkorbVoll`)
- [ ] Antwort mit Turbo (`Accept` Turbo-Stream): 200 Turbo Stream, ersetzt Badge + Flash; ohne Turbo 303 Redirect mit Flash zurück (Referer nur gleiche Origin, sonst Shop)
- [ ] Nutzung nur über Firewall `main` (Session); `/api` bleibt stateless
- [ ] `/` ohne Aktion setzt kein Session-Cookie

### D. Warenkorb-Seite
- [ ] `GET /warenkorb` (`web_warenkorb`): `SessionWarenkorb::anzeigen()`; je Position Kurzinfo (Hersteller/Modell/Version/Farbe/Zustand; Ware kann `null` sein), Preis-Snapshot, Hinweis bei Preisabweichung (aktueller Preis), Hinweis „reserviert“ (gesperrt), Hinweis „nicht mehr verfügbar“ (verkauft/nicht verfügbar; nicht in Summe), Summe; Blöcke mit IDs `warenkorb-inhalt`, `warenkorb-summe`
- [ ] Leerer Warenkorb: Hinweis „Der Warenkorb ist leer.“ + Link zum Shop
- [ ] Entfernen: `POST /warenkorb/entfernen/{id}` mit CSRF; Turbo Stream ersetzt ganzen Block `warenkorb-inhalt` + Badge + Flash; ohne Turbo 303 mit Flash
- [ ] Leeren: `POST /warenkorb/leeren` mit CSRF, 303 mit Flash
- [ ] Tauschen: Link „Variante tauschen“ je Position; `GET /warenkorb/alternativen/{id}` rendert Turbo-Frame `tauschen-{wareId}` mit Alternativen derselben Version
  - [ ] Quelle `WareRepository::findeKatalogSeite` mit Filter `version` (wie `GET /api/v1/waren?version=<id>`), Sortierung Preis aufsteigend, Pagination (Gesamtzahl ungefiltert, im Frame)
  - [ ] Aktuelle Ware und bereits im Warenkorb liegende ausgeblendet; gesperrte mit „reserviert“ weiter wählbar
  - [ ] Anzeige Farbe, Speicher (Eigenschaftswert), Zustand, Preis
  - [ ] Ware nicht im Warenkorb/unbekannt → 404
- [ ] Auswahl tauscht: `POST /warenkorb/tauschen/{alt}/{neu}` mit CSRF; Formular `data-turbo-frame="_top"`; Ablauf `WarenkorbAktionen::tauschen`:
  - [ ] alt nicht im Warenkorb → Meldung, nichts ändern
  - [ ] neu unbekannt/nicht verfügbar → Meldung, alte bleibt
  - [ ] Version von alt ≠ neu → „Getauscht werden kann nur gegen eine Variante derselben Version.“ (Prüfung nur im Frontend, Abgleich im Service)
  - [ ] erst `hinzufuegen(neu)`, dann `entfernen(alt)`; schlägt Hinzufügen fehl (nicht verfügbar, bereits vorhanden, voll), bleibt alte Position, Flash mit Grund
  - [ ] Voller Warenkorb (50): „Der Warenkorb ist voll. Zum Tauschen zuerst eine Position entfernen.“
  - [ ] Erfolg: Flash, 303 auf `/warenkorb`
- [ ] Getauschte Position: neue ID, neuer Preis-Snapshot, am Ende der Liste
- [ ] Kein „Zur Kasse“, keine Bestellung, kein Customer-Login
- [ ] Fachliche Exceptions gezielt abfangen (sonst 500): `WareNichtGefunden`, `WareVerkauft`, `WarenkorbVoll`
- [ ] IDs: `warenkorb-badge`, `flash-meldungen`, `warenkorb-inhalt`, `warenkorb-summe`, `tauschen-{wareId}`

### E. Tests (je Abschnitt zusammen mit der Umsetzung, Red/Green)
- [ ] C: Unit/Integration `warenkorb_anzahl()` ohne Session `0` und startet keine Session, zählt Positionen; Layout rendert Link Warenkorb + Badge-ID
- [ ] C: Liste und Detail öffentlich, verkaufte/gelöschte fehlen, Detail verkauft/gelöscht/unbekannt 404, gesperrte „reserviert“, Detail zeigt alle Angaben, Sortierung Preis aufsteigend, Pagination
- [ ] C: `/` setzt kein Session-Cookie
- [ ] C: Hinzufügen ohne Turbo (Redirect mit Flash, Badge 1), mit Turbo-Stream (Content-Type `text/vnd.turbo-stream.html`, Ziel `warenkorb-badge`), ohne CSRF 403 (nicht im Warenkorb), doppelt, verkauft, unbekannt, Warenkorb voll
- [ ] C: `GET /api/v1/me/warenkorb` mit Web-Session ohne JWT → `401`, kein Session-Cookie
- [ ] D: Seite (leer mit Shop-Link, Positionen und Summe, Preisabweichung, gesperrte mit Hinweis, verkaufte nicht verfügbar und nicht in Summe, kein „Zur Kasse“)
- [ ] D: Entfernen (Redirect, Turbo-Stream ersetzt Inhalt + Badge, ohne CSRF 403), Leeren (mit/ohne CSRF)
- [ ] D: Alternativen nur gleiche Version ohne aktuelle und ohne im Warenkorb liegende; gesperrte enthalten; Ware nicht im Warenkorb 404
- [ ] D: Tauschen ok (neue Position am Ende, alte weg), fremde Version abgelehnt, voller Warenkorb → alte bleibt, neue Ware verkauft → alte bleibt, alt nicht im Korb, ohne CSRF 403
- [ ] D: Integration `WarenkorbAktionen` (Tauschen-Fälle, Alternativen)
- [ ] Gast-Test-Helfer: Warenkorb in Session füllen (Support-Trait)
- [ ] Gesamt: `/api` setzt weiter kein Session-Cookie; bestehende Tests grün (inkl. `SecurityConfigurationTest`)

## Akzeptanzkriterien
- `/` zeigt Warenliste ohne Login; verkaufte und gelöschte Waren fehlen; gesperrte mit „reserviert“; Sortierung und Pagination funktionieren.
- `/waren/{id}` zeigt Detail; verkauft/gelöscht/unbekannt → 404.
- Gast kann Ware in den Warenkorb legen (POST + CSRF); Badge zeigt Anzahl; Fehlerfälle (doppelt, nicht verfügbar, voll) zeigen deutschen Flash; ohne CSRF 403.
- `/` und öffentliche Seiten setzen ohne Aktion kein Session-Cookie.
- `/warenkorb` zeigt Positionen, Summe, Preisabweichung, Hinweis gesperrt/nicht verfügbar; leerer Warenkorb mit Hinweis und Shop-Link.
- Entfernen und Leeren funktionieren (CSRF); Entfernen aktualisiert per Turbo Stream Inhalt, Summe und Badge.
- Tauschen: Alternativen nur derselben Version (ohne aktuelle und bereits im Warenkorb liegende); Erfolg ersetzt Position (neue ID, neuer Snapshot, am Ende); Fehler lässt alte Position bestehen mit Flash.
- Keine 500 bei fachlichen Fehlern.
- Beträge als „1.234,56 €“; Texte deutsch; kein jQuery, kein neues Paket, keine Migration.
- Kein „Zur Kasse“, kein Customer-Login, keine Rollen.
- `/api` stateless, kein Session-Cookie; `/api` mit Web-Session ohne JWT → `401`.
- `composer test`, `composer stan`, `composer cs`, `lint:container`, `lint:twig`: grün.

## Entscheidungen
- Zuschnitt? → Shop + Warenkorb in E2-F3, Voraussetzung E2-F2 (Layout); Aufteilung vom User bestätigt 2026-11-29
- Layout-Schnitt? → Warenkorb-Link, Badge (`warenkorb_anzahl`, Ziel `warenkorb-badge`) und Ersatz der Platzhalter-Startseite in E2-F3
- Web-Controller? → rufen Services direkt (`SessionWarenkorb`, `WareRepository`), kein HTTP-Umweg
- Shop-Detailseite? → ja (`/waren/{id}`); verkaufte Ware 404 im Web (API liefert 200)
- Shop-Filter? → keine; nur Sortierung und Pagination (minimal)
- Alternativen-Quelle beim Tauschen? → `WareRepository::findeKatalogSeite` (kein Katalog-Service vorhanden), Preis aufsteigend
- Tauschen? → Frontend-Ablauf aus E1-F11: `hinzufuegen(neu)` dann `entfernen(alt)`; „gleiche Version“ nur im Frontend geprüft
- CSRF Warenkorb? → Token-ID `warenkorb`, stateless (sonst startet `csrf_token()` auf `/` eine Session); Prüfung per `isCsrfTokenValid`
- Turbo-Antwort? → Turbo-Stream bei `Accept` Turbo-Stream, sonst Flash + 303; Entfernen-Stream ersetzt ganzen Block `warenkorb-inhalt`
- Tausch-Formulare im Turbo-Frame? → `data-turbo-frame="_top"`
- Preis-/Flash-Funktionen? → aus E2-F2 (`preis`, `flash_meldungen`, `ware_reserviert`)
- Customer-Web-Login, Registrierung, Bestellseiten? → nicht hier (Später, siehe `E2-F1-frontend-setup.md`)
- jQuery / Bootstrap-Icons? → nein; Text-Buttons

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

## Developer-Prompt
```text
ZIEL
Öffentlicher Shop (Liste, Detail, Hinzufügen) und Gast-Warenkorb-Seite (Entfernen, Leeren, Tauschen) auf dem Layout aus E2-F2.

VORAB / RISIKEN
- E2-F2 muss umgesetzt sein (Layout, flash_meldungen, preis, ware_reserviert, Seitenwahl).
- Reihenfolge C, D; je Abschnitt Tests (E), Red/Green.
- Session-Regel: Badge/Flash/csrf_token() dürfen auf `/` ohne Aktion keine Session starten; Token-ID `warenkorb` stateless; StartseiteTest-Logik (kein Cookie) bleibt grün.
- Detail verkaufter Ware: Web 404, API 200 (bewusst).
- Tauschen: Ablauf siehe E1-F11 „Hinweise für das Frontend“; Tausch-Formulare data-turbo-frame="_top".
- Stateless-CSRF in Tests: erst GET (Referer), dann Submit; Negativtests ohne Token/fremde Origin.
- strict_variables: PositionsAnsicht.ware kann null sein; alle Variablen übergeben.

VORGABEN
- Symfony-Standard bevorzugen (CSRF, Turbo Streams); kein jQuery, kein neues Paket, keine Migration.
- Web-Controller dünn, Logik in `WarenkorbAktionen` und vorhandenen Services.
- Keine Rollen.

ABLAUF
Skill `feature-umsetzen`.
```
