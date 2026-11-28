---
id: E1-F9
titel: Bestellung – aus Warenkorb (Customer per API und Web, Gast per Web-Session), Sperre
epic: E1
status: finished
voraussetzungen:
  - E1-F2
  - E1-F4
  - E1-F5a
  - E1-F5b
  - E1-F8
---

# E1-F9: Bestellung – aus Warenkorb (Customer per API und Web, Gast per Web-Session), Sperre

## User Story
Als Käufer (angemeldeter Customer oder Gast) will ich die Waren aus meinem Warenkorb bestellen. Nutzen: Kauf abschließen, ohne dass dieselbe Einzelware zeitgleich an andere verkauft wird.

## Aufgaben

### 1. Umfang
- [ ] Nur Backend (Symfony), kein Frontend: keine Twig-Seiten, keine Templates, keine Web-Controller, keine Firewall `main` (Epic 2)
- [ ] Customer-Bestellung: REST-API unter `/api/v1`, JWT (Firewall `api`), DB-Warenkorb (E1-F8)
- [ ] Gast-Bestellung: nur Web (Session-Warenkorb E1-F8, Firewall `main`, Epic 2); keine Gast-API-Routen
- [ ] API komplett stateless: keine Session lesen/anlegen/schreiben (wie E1-F8)
- [ ] Application-Services ohne HTTP-/Session-Bezug; API-Controller (hier) und Web-Controller (Epic 2) rufen dieselben Services
- [ ] Gast-Anbindung an Session: Adapter `SessionBestellung` (Session-Bezug), Service-/Integrationstests mit Session-Mock; Seiten und Routen in Epic 2
- [ ] Bestellvorgang beginnt, wenn der Käufer „bestellen“ auslöst: Warenkorb-Daten gehen in eine `Bestellung` über
- [ ] Nur hier werden Waren gesperrt (nicht im Warenkorb, E1-F8)
- [ ] Gastbestellung ohne Konto möglich; kein „Gast-Customer“ anlegen
- [ ] Keine Rollen
- [ ] Demo-Umfang: kein ordentliches Bestellverfahren; keine Personen-/Adressdaten, keine Zahlung, keine Bestätigungsmail
- [ ] `bestellt` = verbindlich bestellt
- [ ] Nicht in dieser Story: Löschen abgelaufener Bestellungen/Warenkörbe, Admin „freigeben“, Löschkonzept (alles E1-F10)
- [ ] Nicht in dieser Story (Ideen, später): Konto nach Bestellung anlegen, Gastbestellungen einem Konto zuordnen, Gast-Bestellung per API (SPA/App), Bestellungen einsehen
- [ ] Beträge Integer in Cent, EUR fix

### 2. Datenmodell (Entwurf)
- [ ] Entity `Bestellung`: UUID, Customer (nullable), Status, Summe (Cent), Zeitpunkte (Clock: erstellt, läuft ab, abgeschlossen)
- [ ] Keine Bestellnummer, Identifikation nur per UUID
- [ ] Status: `in_bestellung` → `bestellt` / `abgebrochen`; „abgelaufen“ kein Status, abgeleitet aus Ablaufzeitpunkt
- [ ] Keine Personendaten an `Bestellung` (keine E-Mail, Name, Adressen)
- [ ] Entity `Bestellposition`: gehört zu `Bestellung`, Referenz auf `Ware`, Preis (Cent) zum Bestellstart
- [ ] Unique: je `Bestellung` und `Ware` max. eine Position
- [ ] Sperre an `Ware`: `lockedUntil` (nullable Zeitpunkt) + `lockedBy` (nullable Referenz auf `Bestellung`); ersetzt Bool `locked` (Migration, Daten: `locked = true` → freigeben)
- [ ] Altdaten: Waren mit `verkauft = true` (nur Fixtures/Tests, kein Produktivbestand): `verkauft`/`verkauftAm` zurücksetzen, `kaeufer_id` verwerfen; Migration dokumentiert das
- [ ] „Gesperrt“ = `lockedUntil` in der Zukunft (Clock); abgelaufene Sperre zählt als frei
- [ ] Feld `kaeufer` (Customer) an `Ware` entfällt; ersetzt durch `bestellung` (nullable Referenz auf `Bestellung`)
- [ ] Konsistenz an `Ware` (Validator): verkauft ⇒ `verkauftAm` und `bestellung` gesetzt; unverkauft ⇒ beide null
- [ ] `Ware::verkaufen()` ohne Customer-Parameter, stattdessen `Bestellung` und Zeitpunkt; Abschluss setzt `verkauft`, `verkauftAm`, `bestellung`
- [ ] Migration: `kaeufer_id` (FK Customer) entfernen, `bestellung_id` (FK Bestellung) hinzufügen, `locked` → `locked_until`/`locked_by`
- [ ] Foundry-Factories (`Ware`-Factory-Zustand „verkauft“ mit Bestellung)

### 3. Bestellung starten (Sperre)
- [ ] Service `BestellungStarten`: Eingabe = Positionen (Ware-ID, Warenkorb-Snapshot) + optional Customer; ohne HTTP-/Session-Bezug
- [ ] Customer: Positionen aus DB-Warenkorb; kein Body mit Ware-IDs
- [ ] Gast: Positionen liefert der Web-Aufrufer aus `SessionWarenkorb` (Epic 2)
- [ ] Leerer Warenkorb → 409 Problem Details (Typ `warenkorb-leer`)
- [ ] Alle Waren in einer Transaktion sperren: alles oder nichts
- [ ] Sperre: `lockedUntil` = jetzt + 60 min, `lockedBy` = Bestellung (Status `in_bestellung`)
- [ ] Ware verkauft, gelöscht, unbekannt, von anderer Bestellung gesperrt → Bestellung startet nicht, 409 Problem Details mit betroffenen Waren und Grund
- [ ] Parallele Bestellungen auf dieselbe Ware: Optimistic Locking (`revision`), Verlierer → 409, keine Sperre gesetzt
- [ ] Max. 50 Waren je Bestellung (wie Warenkorb E1-F8)
- [ ] Höchstens eine laufende Bestellung (`in_bestellung`) je Customer bzw. je Gast-Session (Bestell-ID in Session); Neustart gibt die alte Bestellung frei (Sperren frei, `abgebrochen`) und erzeugt neue
- [ ] Preis je Position = aktueller Preis `Ware::getPreis()` zum Bestellstart (nicht Warenkorb-Snapshot)
- [ ] Antwort: Bestell-ID, `lockedUntil`, Positionen (je Position Warenkorb-Preis, Bestellpreis, Abweichungs-Flag), Summe aus Bestellpreisen
- [ ] Gast: `SessionBestellung` merkt Bestell-ID in der Session

### 4. Bestellung abschließen
- [ ] Service `BestellungAbschliessen`: Eingabe = Bestellung + Käufer-Kontext (Customer oder Gast-Session); keine Personendaten, kein Body
- [ ] Zugriff: Customer nur eigene Bestellung; Gast nur Bestellung, deren ID in der eigenen Session steht (`SessionBestellung`) und die keinen Customer hat
- [ ] Prüfung: Bestellung noch gültig (nicht abgelaufen, nicht abgebrochen), Sperren gehören zu dieser Bestellung
- [ ] Abgelaufen → 409 Problem Details (`bestellung-abgelaufen`), nichts verkauft
- [ ] Erfolg: Bestellung `bestellt`, je Ware `verkauft` = true, `verkauftAm`, `bestellung`, Sperre entfernt
- [ ] Customer: bestellte Positionen aus DB-Warenkorb entfernen
- [ ] Gast: bestellte Positionen aus `SessionWarenkorb` entfernen, Bestell-ID aus Session entfernen (`SessionBestellung`)
- [ ] Keine Bestätigungsmail

### 5. Abbrechen, Ablauf
- [ ] Bestellung abbrechen: Sperren der Bestellung freigeben, Bestellung `abgebrochen`; Gast: Bestell-ID aus Session entfernen
- [ ] Ablauf nach 60 min: Sperre wirkungslos (lazy, per `lockedUntil`), Abschließen abgelehnt
- [ ] Physisches Löschen abgelaufener Bestellungen: E1-F10 (Cronjob)
- [ ] Customer-Soft-Delete (E1-F2): laufende Bestellung (`in_bestellung`) des Customers abbrechen, Sperren freigeben
- [ ] Abgeschlossene Bestellungen eines gelöschten Customers bleiben unverändert
- [ ] Admin „freigeben“: nicht hier, E1-F10

### 6. Warenkorb-Anzeige (aus E1-F8 verschoben)
- [ ] Gilt für DB-Warenkorb (API) und `SessionWarenkorb`
- [ ] Position mit Flag `gesperrt`, wenn Ware von anderer Bestellung gesperrt (E1-F8 wertete `locked` nicht aus)
- [ ] Eigene laufende Bestellung: Flag unterscheidbar (z. B. `inEigenerBestellung`); Gast: über Bestell-ID in Session
- [ ] Summe: fremd gesperrte Position bleibt in Summe (Sperre temporär); Bestellstart liefert 409 mit Liste
- [ ] Hinzufügen gesperrter Ware bleibt erlaubt (E1-F8)

### 7. Admin-API-Anpassung (E1-F5b betroffen)
- [ ] `Admin\WareResponse`: `locked` (abgeleitet aus `lockedUntil`), `lockedUntil`, `lockedBestellungId` (Bestell-ID der Sperre)
- [ ] `Admin\WareResponse`: `kaeufer` entfällt, ersetzt durch `bestellungId` (null bei unverkauft); API-Bruch akzeptiert
- [ ] `KatalogWareResponse`: `locked` bleibt, abgeleitet aus `lockedUntil`; keine Bestell-/Sperr-IDs öffentlich
- [ ] OpenAPI-Texte `WareController` (Admin): `kaeufer` → `bestellungId`; 409-Fälle gemäß E1-F5c
- [ ] Request-DTOs weiter ohne Sperr-/Verkaufsfelder (`locked`, `lockedUntil`, `verkauft`, `verkauftAm`, `bestellungId`; Mass Assignment → 422)
- [ ] Preis ändern und Löschen gesperrter Ware → 409: Regeln in `E1-F5c-admin-preis-sperre.md`, Umsetzung dort

### 8. API / Doku (Customer-Bestellung)
- [ ] Routen-Entwurf, nur Customer (JWT, Firewall `api`), nur eigene Bestellung, kein Voter, fremde/unbekannte ID → 404 (wie E1-F8):
  - `POST /api/v1/me/bestellungen` – starten, sperren (kein Body)
  - `POST /api/v1/me/bestellungen/{id}/abschliessen` – abschließen (kein Body)
  - `DELETE /api/v1/me/bestellungen/{id}` – abbrechen
- [ ] Ohne gültiges Customer-JWT → 401 Problem Details; unbestätigter/gelöschter Customer → 401 (wie E1-F2)
- [ ] DTOs + Serializer-Gruppen, Fehler als Problem Details (E1-F2), stabile `type`-Werte
- [ ] Rate Limiting: Bestellstart 5 / h und `abschliessen` 5 / h je Customer (Limiter im API-Controller); Gast je IP gleiche Werte, Limiter hier konfiguriert, Anwendung im Web-Controller (Epic 2)
- [ ] OpenAPI-Doku (`nelmio/api-doc-bundle`)
- [ ] Funktionstests je Endpoint; Gast-Pfad auf Service-/Integrationsebene (Session-Mock)

## Akzeptanzkriterien
- Bestellung starten (Customer, API): alle Waren gesperrt, `lockedUntil` = jetzt + 60 min (MockClock), `lockedBy` = Bestellung
- Bestellung starten (Gast, Service mit Session-Positionen, ohne Konto): gleiche Wirkung, Bestellung ohne Customer
- Keine Gast-API-Route; API legt keine Session an, kein `Set-Cookie`
- Gast: Bestell-ID in der Session; Zugriff auf Abschließen/Abbrechen nur mit dieser Session; andere Session → abgelehnt
- Leerer Warenkorb → 409, nichts gesperrt
- Warenkorb (E1-F8) setzt keine Sperre; erst Bestellstart sperrt
- Eine Ware nicht sperrbar (verkauft, gelöscht, unbekannt, fremd gesperrt) → 409, keine Ware gesperrt
- Zwei parallele Bestellungen auf dieselbe Ware: genau eine erfolgreich, andere 409
- Abschließen ohne Body: Bestellung `bestellt`, Waren `verkauft` = true mit `verkauftAm` und `bestellung`, Sperren entfernt, Preis und Summe stimmen
- Abschließen Customer: bestellte Positionen aus DB-Warenkorb entfernt; Gast: aus Session-Warenkorb entfernt
- Gastbestellung: Bestellung ohne Customer, kein Customer angelegt
- Keine Personendaten an `Bestellung`, keine Mail versendet
- Abschließen nach 60 min → abgelehnt, nichts verkauft, Waren wieder sperrbar
- Abgelaufene Sperre: andere Käufer können Ware sperren
- Abbrechen: Sperren frei, Bestellung `abgebrochen`
- Customer-Soft-Delete: laufende Bestellung abgebrochen, Sperren frei, abgeschlossene Bestellungen unverändert
- Warenkorb-Anzeige (DB und Session): Flag `gesperrt` bei fremd gesperrter Ware
- Customer-Routen ohne gültiges JWT → 401; fremde Bestell-ID → 404
- Preis im Warenkorb-Snapshot abweichend: Bestellposition nutzt aktuellen Preis; Antwort zeigt Warenkorb-Preis, Bestellpreis, Flag
- 51. Ware bzw. Warenkorb > 50 nicht möglich; Bestellung mit 50 Waren startet
- Zweiter Start bei laufender eigener Bestellung: alte abgebrochen und freigegeben, neue gesperrt
- Rate Limit: 6. Start innerhalb 1 h → 429 Problem Details
- Warenkorb-Anzeige: fremd gesperrte Ware zählt in Summe
- Migration setzt Altdaten `verkauft` zurück
- `Ware` ohne `kaeufer`; verkauft ⇒ `verkauftAm` und `bestellung` gesetzt (sonst nicht speicherbar); unverkauft ⇒ beide null
- Admin-Antwort Ware: `bestellungId` statt `kaeufer`; `locked` abgeleitet aus `lockedUntil`; Katalog-Antwort `locked` abgeleitet
- Migration entfernt `locked`-Bool und `kaeufer_id`, ergänzt `locked_until`, `locked_by`, `bestellung_id`; Schema in sync
- PHPUnit, PHPStan (Level 8), PHPCS (PSR-12) grün

## Entscheidungen
- Wording: „Checkout“ und „Bezahlung“ heißen überall „Bestellung“ → User 2026-11-28
- Zahlungsabwicklung (Zahlungsanbieter) bleibt außerhalb; nur sprachlich heißt der Vorgang Bestellung; `bestellt` = verbindlich bestellt → User 2026-11-28
- Bestellung entsteht beim „bestellen“/„zahlen“: Warenkorb-Daten gehen in `Bestellung` über; Waren werden nur hier gesperrt, nicht im Warenkorb → User 2026-11-28
- Bestellvorgang = `Bestellung` mit Status (keine eigene Entity `Checkout`) → folgt aus User 2026-11-28
- Gastbestellung ohne Konto möglich; Bestellung mit optionalem Customer (nullable) → User 2026-11-27
- Kein „Gast-Customer“ anlegen → User 2026-11-27
- Konto nach Bestellung anlegen / Gastbestellungen zuordnen → optional, später (Idee) → User 2026-11-27
- Sperre hängt an Bestellung, nicht am Customer; ersetzt Idee `lockedBy` = Customer → User 2026-11-27
- Sperre/Bestellvorgang dauert 60 min (1 Stunde), danach Sperre frei; ersetzt 30 min aus E1-F8 → User 2026-11-28
- Abgelaufene Bestellungen werden gelöscht; Cronjob später, eigene Story E1-F10 (dort auch Warenkörbe) → User 2026-11-28
- Admin „freigeben“ (`POST /api/v1/admin/waren/{id}/freigeben`) → E1-F10, nicht E1-F9 → User 2026-11-28
- Löschkonzept/Aufbewahrung (DSGVO) → E1-F10 → User 2026-11-28
- Keine Pflichtfelder, keine Adress-/Personendaten, keine Vorbelegung aus Profil: kein ordentliches Bestellverfahren nötig (Demo) → User 2026-11-28; ersetzt Snapshot-Entscheidung vom 2026-11-27
- Zahlung und Bestätigungsmail verworfen (Demo) → User 2026-11-28; ersetzt „Bestätigungsmail an Bestell-E-Mail“ vom 2026-11-27
- Bestellungen einsehen (Customer/Gast) → nicht in dieser Story → PO-Folge (Mail entfällt; Empfehlung bestätigt, Antwort des Users bezog sich auf Mail)
- Gast-Warenkorb nur in der Session (Web, Firewall `main`); keine Gast-API-Routen; API komplett stateless; API-Login ohne Übernahme → aus E1-F8 (User 2026-11-28); ersetzt „Gast-Warenkorb: Web = Session, API = Client“
- Gastbestellung nur über Web (Session-Warenkorb, Epic 2 für Seiten/Controller); Customer-Bestellung über API (JWT, DB-Warenkorb) und Web; gemeinsamer Application-Service → folgt aus E1-F8 (User 2026-11-28)
- `wareIds` im Start-Request entfällt; Customer-Start ohne Body → folgt aus E1-F8
- `bestellToken` für Gäste entfällt; Gast-Folgeschritte (Abschließen/Abbrechen) über Bestell-ID in der Session (`SessionBestellung`) → folgt aus E1-F8
- Abgrenzung: E1-F9 liefert Domänen-/Application-Logik, Customer-API, Adapter `SessionBestellung`; Web-Seiten, Web-Controller, Routen, Firewall `main` in Epic 2 (wie E1-F8) → folgt aus E1-F8
- Optimistic Locking per `revision` an `Ware` → aus E1-F5a
- Warenkorb-Anzeige „von anderer Bestellung gesperrt“ → hierher verschoben aus E1-F8
- Beim Verkauf ist kein Customer nötig; `kaeufer` an `Ware` entfällt, ersetzt durch `bestellung` (Admin-Antwort `bestellungId`) → User 2026-11-27 (ersetzt Frage „Käufer-Feld an `Ware`“; überholt E1-F5a/E1-F5b)
- Konsistenz: verkauft ⇒ `verkauftAm` + `bestellung`; unverkauft ⇒ beide null → User 2026-11-27
- API-Bruch Admin-Antwort (`kaeufer` → `bestellungId`) akzeptiert → User 2026-11-27
- Admin darf gesperrte Ware weder löschen noch Preis ändern → 409; Regeln in E1-F5c → User 2026-11-27
- Admin wartet bis Sperrende (60 min) oder nutzt „freigeben“ (E1-F10) vor Löschen/Preisänderung → PO-Folge
- Katalog-Antwort behält `locked`, abgeleitet aus `lockedUntil` → PO-Entscheidung
- Feldname Sperr-Bestellung in Admin-Antwort: `lockedBestellungId` → PO-Entscheidung

- Routen `POST /api/v1/me/bestellungen`, `POST .../{id}/abschliessen`, `DELETE .../{id}` → wie Empfehlung, User 2026-11-28
- Limit 50 Waren je Bestellung (wie Warenkorb) → wie Empfehlung, User 2026-11-28
- Preis bei Abweichung: aktueller Preis zum Bestellstart; Antwort zeigt beide Preise + Flag → wie Empfehlung, User 2026-11-28
- Altdaten: `verkauft` zurücksetzen → wie Empfehlung, User 2026-11-28
- Stati `in_bestellung`, `bestellt`, `abgebrochen`; `abgelaufen` abgeleitet → wie Empfehlung, User 2026-11-28
- Bestellnummer entfällt, nur UUID → wie Empfehlung, User 2026-11-28
- Eigene Sperre: eine laufende Bestellung je Käufer, Neustart gibt alte frei → wie Empfehlung, User 2026-11-28
- Gesperrte Ware zählt in Warenkorb-Summe → wie Empfehlung, User 2026-11-28
- Rate Limit 5 / h Start und Abschluss je Customer/IP → wie Empfehlung, User 2026-11-28

Architektur-Entwurf (alles wie Empfehlung, User 2026-11-28):
- Neustart mit Konflikt (eine Ware nicht bestellbar) → alte laufende Bestellung bleibt bestehen (alles oder nichts)
- Abschluss abgelaufener Bestellung → 409 `/problems/bestellung-abgelaufen` (nicht 410)
- Admin-Antwort bei abgelaufener Sperre → `lockedUntil` = null, `lockedBestellungId` = null, `locked` = false
- Abbrechen abgebrochener Bestellung → 204 (idempotent); Abbrechen oder erneut Abschließen abgeschlossener → 409 `/problems/bestellung-abgeschlossen`; Abbrechen abgelaufener laufender → 204
- Abschließen abgebrochener Bestellung → 409 `/problems/bestellung-abgebrochen`
- Rate Limit zählt jeden Versuch, auch abgelehnte
- Start → 201 ohne Location-Header (kein GET einer Bestellung)
- `Bestellposition` speichert Bestellpreis (`Ware::getPreis()` beim Start) und Warenkorb-Preis (nur Anzeige)
- Kein Feld `abgebrochenAm`
- Gäste ohne DB-Mutex (Session-Locking reicht); Customer serialisiert über Warenkorb-Sperre (`FOR UPDATE`)
- Nebenläufigkeit Waren: Optimistic Locking über bestehendes `revision`; Konflikt → 409 `/problems/bestellung-konflikt`, nichts gesperrt
- Neue Problem-Typen: `warenkorb-leer` (409), `waren-nicht-bestellbar` (409, Liste `waren[{wareId, grund}]`, Gründe `unbekannt|geloescht|verkauft|gesperrt`), `bestellung-konflikt` (409), `bestellung-nicht-gefunden` (404), `bestellung-abgelaufen` (409), `bestellung-abgebrochen` (409), `bestellung-abgeschlossen` (409); `warenkorb-voll` wiederverwendet
- Warenkorb-Anzeige: Flags `gesperrt` (fremde Bestellung) und `inEigenerBestellung`; gesperrte Ware zählt weiter in Summe

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

keine

## Developer-Prompt
```text
Ziel: E1-F9 umsetzen: Bestellung (Customer-API /api/v1/me/bestellungen, Service-Ebene + SessionBestellung für Gast), Sperre an Ware (lockedUntil/lockedBy, 60 min), Umbau kaeufer -> bestellung.
Vorab/Risiken:
- Bricht E1-F5a/E1-F5b (Ware-Entity, Admin-/Katalog-Responses, Factories, Tests): bestehende Tests mit locked/kaeufer anpassen.
- E1-F8 nennt 30 min Sperre; maßgeblich ist hier 60 min (User 2026-11-28). E1-F8-Warenkorb wertet locked nicht aus: Anzeige-Flag `gesperrt` ergänzen (Aufgabe 6).
- Preis aus Ware::getPreis() zum Bestellstart nehmen, nie aus Warenkorb-Snapshot (Security-Hinweis E1-F8).
Vorgaben:
- Keine Personendaten, Zahlung, Mail, Bestellnummer; Abschließen ohne Body.
- Nicht umsetzen: Admin „freigeben“, Löschen abgelaufener Bestellungen/Warenkörbe (E1-F10).
- Services ohne HTTP-/Session-Bezug; Controller dünn; API stateless; Firewall `main` existiert nicht (Epic 2), Gast-Pfad nur Service-/Integrationstests mit Session-Mock.
- Problem-Typen, Statuscodes und Verhalten (Abbrechen idempotent, Start 201 ohne Location, Rate Limit zählt alle Versuche): Abschnitt Entscheidungen „Architektur-Entwurf“. Ablauf lazy per lockedUntil.
Ablauf: Skill feature-umsetzen.
```
