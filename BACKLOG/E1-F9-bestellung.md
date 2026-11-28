---
id: E1-F9
titel: Bestellung – aus Warenkorb (Customer per API und Web, Gast per Web-Session), Sperre, Bestätigungsmail
epic: E1
status: Offen
voraussetzungen:
  - E1-F2
  - E1-F4
  - E1-F5a
  - E1-F5b
  - E1-F8
---

# E1-F9: Bestellung – aus Warenkorb (Customer per API und Web, Gast per Web-Session), Sperre, Bestätigungsmail

## User Story
Als Käufer (angemeldeter Customer oder Gast) will ich die Waren aus meinem Warenkorb bestellen. Nutzen: Kauf abschließen, ohne dass dieselbe Einzelware zeitgleich an andere verkauft wird.

## Aufgaben
> Entwurf. Endgültig erst nach Beantwortung der offenen Fragen.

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
- [ ] Keine Zahlungsabwicklung (kein Zahlungsanbieter); `bestellt` = verbindlich bestellt
- [ ] Nicht in dieser Story (Ideen, später): Konto nach Bestellung anlegen, Gastbestellungen einem Konto zuordnen, Gast-Bestellung per API (SPA/App)
- [ ] Beträge Integer in Cent, EUR fix

### 2. Datenmodell (Entwurf)
- [ ] Entity `Bestellung`: UUID, Customer (nullable), Status, Summe (Cent), Zeitpunkte (Clock), Bestellnummer (siehe Offene Fragen)
- [ ] Status (Vorschlag): `in_bestellung` → `bestellt` / `abgebrochen` / `abgelaufen` (siehe Offene Fragen)
- [ ] Snapshot an `Bestellung` (auch bei Customer): E-Mail, Anrede, Vorname, Nachname, Rechnungsadresse, Lieferadresse
- [ ] Personendaten erst beim Abschließen gespeichert, nicht beim Bestellstart
- [ ] Entity `Bestellposition`: gehört zu `Bestellung`, Referenz auf `Ware`, Preis (Cent) zum Bestellstart
- [ ] Unique: je `Bestellung` und `Ware` max. eine Position
- [ ] Sperre an `Ware`: `lockedUntil` (nullable Zeitpunkt) + `lockedBy` (nullable Referenz auf `Bestellung`); ersetzt Bool `locked` (Migration, Daten: `locked = true` → freigeben)
- [ ] „Gesperrt“ = `lockedUntil` in der Zukunft (Clock); abgelaufene Sperre zählt als frei
- [ ] Feld `kaeufer` (Customer) an `Ware` entfällt; ersetzt durch `bestellung` (nullable Referenz auf `Bestellung`)
- [ ] Konsistenz an `Ware` (Validator): verkauft ⇒ `verkauftAm` und `bestellung` gesetzt; unverkauft ⇒ beide null
- [ ] `Ware::verkaufen()` ohne Customer-Parameter, stattdessen `Bestellung` und Zeitpunkt; Abschluss setzt `verkauft`, `verkauftAm`, `bestellung`
- [ ] Migration: `kaeufer_id` (FK Customer) entfernen, `bestellung_id` (FK Bestellung) hinzufügen, `locked` → `locked_until`/`locked_by` (Altdaten: Offene Fragen)
- [ ] Foundry-Factories (`Ware`-Factory-Zustand „verkauft“ mit Bestellung)

### 3. Bestellung starten (Sperre)
- [ ] Service `BestellungStarten`: Eingabe = Positionen (Ware-ID, Warenkorb-Snapshot) + optional Customer; ohne HTTP-/Session-Bezug
- [ ] Customer: Positionen aus DB-Warenkorb; kein Body mit Ware-IDs
- [ ] Gast: Positionen liefert der Web-Aufrufer aus `SessionWarenkorb` (Epic 2)
- [ ] Leerer Warenkorb → 409 Problem Details (Typ `warenkorb-leer`)
- [ ] Alle Waren in einer Transaktion sperren: alles oder nichts
- [ ] Sperre: `lockedUntil` = jetzt + 30 min, `lockedBy` = Bestellung (Status `in_bestellung`)
- [ ] Ware verkauft, gelöscht, unbekannt, von anderer Bestellung gesperrt → Bestellung startet nicht, 409 Problem Details mit betroffenen Waren und Grund
- [ ] Parallele Bestellungen auf dieselbe Ware: Optimistic Locking (`revision`), Verlierer → 409, keine Sperre gesetzt
- [ ] Eigene bestehende Sperre: Verhalten siehe Offene Fragen
- [ ] Preis je Position: siehe Offene Fragen (Preisabweichung)
- [ ] Antwort: Bestell-ID, `lockedUntil`, Positionen, Summe
- [ ] Gast: `SessionBestellung` merkt Bestell-ID in der Session

### 4. Bestellung abschließen
- [ ] Service `BestellungAbschliessen`: Eingabe = Bestellung + Käufer-Kontext (Customer oder Gast-Session) + Personendaten
- [ ] Eingabe: E-Mail, Anrede, Vorname, Nachname, Rechnungsadresse, ggf. abweichende Lieferadresse (Pflichtfelder: Offene Fragen)
- [ ] Zugriff: Customer nur eigene Bestellung; Gast nur Bestellung, deren ID in der eigenen Session steht (`SessionBestellung`) und die keinen Customer hat
- [ ] Prüfung: Bestellung noch gültig (nicht abgelaufen, nicht abgebrochen), Sperren gehören zu dieser Bestellung
- [ ] Abgelaufen → 409/410 Problem Details, nichts verkauft
- [ ] Erfolg: Bestellung `bestellt`, je Ware `verkauft` = true, `verkauftAm`, Sperre entfernt
- [ ] Customer: bestellte Positionen aus DB-Warenkorb entfernen
- [ ] Gast: bestellte Positionen aus `SessionWarenkorb` entfernen, Bestell-ID aus Session entfernen (`SessionBestellung`)
- [ ] Bestätigungsmail an Bestell-E-Mail (Mailer), Deutsch, Text-Mail, Absender per `.env`
- [ ] Mailinhalt: Bestellnummer, Positionen, Preise, Summe, Adressen
- [ ] Mailversand scheitert → Bestellung bleibt gültig, Fehler loggen (Monolog)

### 5. Abbrechen, Ablauf, Freigabe
- [ ] Bestellung abbrechen: Sperren der Bestellung freigeben, Bestellung `abgebrochen`; Gast: Bestell-ID aus Session entfernen
- [ ] Ablauf nach 30 min: Sperre wirkungslos, Bestellvorgang beendet (Status `abgelaufen`), Abschließen abgelehnt
- [ ] Wie Ablauf technisch beendet wird (lazy / Console-Command): Offene Fragen
- [ ] Customer-Soft-Delete (E1-F2): laufende Bestellung (`in_bestellung`) des Customers abbrechen, Sperren freigeben
- [ ] Abgeschlossene Bestellungen eines gelöschten Customers bleiben unverändert
- [ ] Admin-Aktion `POST /api/v1/admin/waren/{id}/freigeben` (Admin-Firewall E1-F4): hebt Sperre auf, Bestellvorgang endet (Details: Offene Fragen)

### 6. Warenkorb-Anzeige (aus E1-F8 verschoben)
- [ ] Gilt für DB-Warenkorb (API) und `SessionWarenkorb`
- [ ] Position mit Flag `gesperrt`, wenn Ware von anderer Bestellung gesperrt (E1-F8 wertete `locked` nicht aus)
- [ ] Eigene laufende Bestellung: Flag unterscheidbar (z. B. `inEigenerBestellung`); Gast: über Bestell-ID in Session
- [ ] Wirkung auf Summe: Offene Fragen
- [ ] Hinzufügen gesperrter Ware bleibt erlaubt (E1-F8)

### 7. Admin-API-Anpassung (E1-F5b betroffen)
- [ ] `Admin\WareResponse`: `locked` (abgeleitet aus `lockedUntil`), `lockedUntil`, `lockedBestellungId` (Bestell-ID der Sperre)
- [ ] `Admin\WareResponse`: `kaeufer` entfällt, ersetzt durch `bestellungId` (null bei unverkauft); API-Bruch akzeptiert
- [ ] `KatalogWareResponse`: `locked` bleibt, abgeleitet aus `lockedUntil`; keine Bestell-/Sperr-IDs öffentlich
- [ ] OpenAPI-Texte `WareController` (Admin): `kaeufer` → `bestellungId`; 409-Fälle gemäß E1-F5c
- [ ] Request-DTOs weiter ohne Sperr-/Verkaufsfelder (`locked`, `lockedUntil`, `verkauft`, `verkauftAm`, `bestellungId`; Mass Assignment → 422)
- [ ] Preis ändern und Löschen gesperrter Ware → 409: Regeln in `E1-F5c-admin-preis-sperre.md`, Umsetzung dort

### 8. API / Doku (Customer-Bestellung)
- [ ] Routen-Entwurf, nur Customer (JWT, Firewall `api`), nur eigene Bestellung, kein Voter, fremde/unbekannte ID → 404 (wie E1-F8; Pfade: Offene Fragen):
  - `POST /api/v1/me/bestellungen` – starten, sperren (kein Body)
  - `POST /api/v1/me/bestellungen/{id}/abschliessen` – Daten + Bestellung abschließen
  - `DELETE /api/v1/me/bestellungen/{id}` – abbrechen
  - `POST /api/v1/admin/waren/{id}/freigeben` – Sperre aufheben (Admin)
- [ ] Ohne gültiges Customer-JWT → 401 Problem Details; unbestätigter/gelöschter Customer → 401 (wie E1-F2)
- [ ] DTOs + Serializer-Gruppen, Validator, Fehler als Problem Details (E1-F2), stabile `type`-Werte
- [ ] Rate Limiting (Offene Fragen): Customer-Limiter im API-Controller; Gast-Limiter (je IP) als konfigurierter Limiter hier, Anwendung im Web-Controller (Epic 2)
- [ ] OpenAPI-Doku (`nelmio/api-doc-bundle`)
- [ ] Funktionstests je Endpoint; Gast-Pfad auf Service-/Integrationsebene (Session-Mock)

## Akzeptanzkriterien
> Entwurf. Nach Klärung der offenen Fragen finalisieren.
- Bestellung starten (Customer, API): alle Waren gesperrt, `lockedUntil` = jetzt + 30 min (MockClock), `lockedBy` = Bestellung
- Bestellung starten (Gast, Service mit Session-Positionen, ohne Konto): gleiche Wirkung, Bestellung ohne Customer
- Keine Gast-API-Route; API legt keine Session an, kein `Set-Cookie`
- Gast: Bestell-ID in der Session; Zugriff auf Abschließen/Abbrechen nur mit dieser Session; andere Session → abgelehnt
- Leerer Warenkorb → 409, nichts gesperrt
- Warenkorb (E1-F8) setzt keine Sperre; erst Bestellstart sperrt
- Eine Ware nicht sperrbar (verkauft, gelöscht, unbekannt, fremd gesperrt) → 409, keine Ware gesperrt
- Zwei parallele Bestellungen auf dieselbe Ware: genau eine erfolgreich, andere 409
- Abschließen: Bestellung `bestellt`, Waren `verkauft` = true mit `verkauftAm`, Sperren entfernt, Preis und Summe stimmen
- Abschließen Customer: bestellte Positionen aus DB-Warenkorb entfernt; Gast: aus Session-Warenkorb entfernt
- Bestellung speichert E-Mail, Name, Adressen als Snapshot, auch bei Customer; spätere Profiländerung ändert sie nicht
- Gastbestellung: Bestellung ohne Customer, kein Customer angelegt
- Bestätigungsmail an Bestell-E-Mail (Mailer-Assertion), Inhalt laut Aufgabe 4
- Abschließen nach 30 min → abgelehnt, nichts verkauft, Waren wieder sperrbar
- Abgelaufene Sperre: andere Käufer können Ware sperren
- Abbrechen: Sperren frei, Bestellung `abgebrochen`
- Customer-Soft-Delete: laufende Bestellung abgebrochen, Sperren frei, abgeschlossene Bestellungen unverändert
- Warenkorb-Anzeige (DB und Session): Flag `gesperrt` bei fremd gesperrter Ware
- Admin „freigeben“: Sperre aufgehoben; ohne Admin-JWT → 401
- Customer-Routen ohne gültiges JWT → 401; fremde Bestell-ID → 404
- Preis im Warenkorb-Snapshot abweichend vom aktuellen Preis: Verhalten laut Entscheidung (Offene Fragen)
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
- E-Mail, Name, Rechnungs-/Lieferadresse als Snapshot an der Bestellung, auch bei Customern → User 2026-11-27
- Bestätigungsmail an Bestell-E-Mail → User 2026-11-27
- Kein „Gast-Customer“ anlegen → User 2026-11-27
- Konto nach Bestellung anlegen / Gastbestellungen zuordnen → optional, später (Idee) → User 2026-11-27
- Sperre hängt an Bestellung, nicht am Customer; ersetzt Idee `lockedBy` = Customer → User 2026-11-27
- Sperre 30 min, danach Freigabe und Bestellvorgang beendet → aus E1-F8
- Gast-Warenkorb nur in der Session (Web, Firewall `main`); keine Gast-API-Routen; API komplett stateless; API-Login ohne Übernahme → aus E1-F8 (User 2026-11-28); ersetzt „Gast-Warenkorb: Web = Session, API = Client“
- Gastbestellung nur über Web (Session-Warenkorb, Epic 2 für Seiten/Controller); Customer-Bestellung über API (JWT, DB-Warenkorb) und Web; gemeinsamer Application-Service → folgt aus E1-F8 (User 2026-11-28)
- `wareIds` im Start-Request entfällt; Customer-Start ohne Body → folgt aus E1-F8
- `bestellToken` für Gäste entfällt; Gast-Folgeschritte (Abschließen/Abbrechen) über Bestell-ID in der Session (`SessionBestellung`) → folgt aus E1-F8
- Abgrenzung: E1-F9 liefert Domänen-/Application-Logik, Customer-API, Adapter `SessionBestellung`; Web-Seiten, Web-Controller, Routen, Firewall `main` in Epic 2 (wie E1-F8) → folgt aus E1-F8
- Optimistic Locking per `revision` an `Ware` → aus E1-F5a
- Admin-Aktion „Sperre aufheben“ gehört in diese Story → aus E1-F5a/E1-F5b/E1-F8
- Warenkorb-Anzeige „von anderer Bestellung gesperrt“ → hierher verschoben aus E1-F8
- Beim Verkauf ist kein Customer nötig; `kaeufer` an `Ware` entfällt, ersetzt durch `bestellung` (Admin-Antwort `bestellungId`) → User 2026-11-27 (ersetzt Frage „Käufer-Feld an `Ware`“; überholt E1-F5a/E1-F5b)
- Konsistenz: verkauft ⇒ `verkauftAm` + `bestellung`; unverkauft ⇒ beide null → User 2026-11-27
- API-Bruch Admin-Antwort (`kaeufer` → `bestellungId`) akzeptiert → User 2026-11-27
- Admin darf gesperrte Ware weder löschen noch Preis ändern → 409; Regeln in E1-F5c → User 2026-11-27
- Admin muss gesperrte Ware vor Löschen per „freigeben“ entsperren → PO-Folge
- Katalog-Antwort behält `locked`, abgeleitet aus `lockedUntil` → PO-Entscheidung
- Feldname Sperr-Bestellung in Admin-Antwort: `lockedBestellungId` → PO-Entscheidung

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

- **Routen Customer-API:** Pfade? (Empfehlung: `POST /api/v1/me/bestellungen`, `POST /api/v1/me/bestellungen/{id}/abschliessen`, `DELETE /api/v1/me/bestellungen/{id}`; analog `/me/warenkorb` (E1-F8), nur JWT-Customer, fremde ID → 404 ohne Voter. Optionen: wie Empfehlung / `/api/v1/bestellungen` mit Besitzprüfung)
- **Limit Waren je Bestellung:** Warenkorb erlaubt max. 50 Positionen (E1-F8), bisheriger Entwurf max. 20 je Bestellung – Widerspruch. (Empfehlung: angleichen auf 50, damit jeder Warenkorb bestellbar ist; Missbrauchsschutz über Rate Limiting und 30-min-Ablauf. Optionen: 50 / bewusst 20, dann Start mit 409 `bestellung-limit` und klarer Meldung „max. 20 Waren je Bestellung“)
- **Preisabweichung bei Bestellung:** Warenkorb-Snapshot (DB oder Session, evtl. alt) ≠ aktueller Preis. (Empfehlung: Bestellung nutzt aktuellen Preis zum Bestellstart; Antwort zeigt je Position Warenkorb-Preis, Bestellpreis und Abweichungs-Flag; Preis danach durch Sperre gesichert (E1-F5c). Optionen: aktuell / Warenkorb-Snapshot / Abbruch mit 409)
- **Altdaten Migration:** Bestehende Waren mit `verkauft = true` haben `kaeufer_id`, aber keine Bestellung (Verkauf bisher nur über Fixtures/Tests). Wie migrieren? (Empfehlung: kein Produktivbestand, `verkauft`/`verkauftAm` bei Altdaten zurücksetzen und Migration dokumentieren. Optionen: zurücksetzen / Platzhalter-Bestellung je Altverkauf anlegen / Konsistenz nur per Validator, Altdaten bleiben ohne `bestellung`)
- **Bestellstatus:** Welche Namen und Stati? (Empfehlung: `in_bestellung` (Sperre läuft, Personendaten fehlen), `bestellt`, `abgebrochen`, `abgelaufen`; weitere Stati (z. B. `versendet`) später. Name `offen` vermeiden: Verwechslung mit Backlog-Status. Optionen: wie Empfehlung / anderer Name für Startstatus (z. B. `offen`) / mehr Stati)
- **Pflichtfelder Adresse:** Welche? (Empfehlung: Anrede, Vorname, Nachname, Straße + Hausnummer (ein Feld), PLZ, Ort, Land = fix `DE` ohne Feld; Rechnungsadresse Pflicht, Lieferadresse optional (Default = Rechnungsadresse), kein Telefon, kein Firmenname. Optionen: wie Empfehlung / Länderauswahl / zusätzliche Felder)
- **Customer-Daten:** Vorbelegung aus Profil? (Empfehlung: Request enthält immer alle Felder; API-Client belegt aus `/me` vor, Web-Formular (Epic 2) belegt aus Customer vor; Customer hat kein Adressbuch (später). Optionen: wie Empfehlung / Adresse im Profil speichern)
- **Bestellnummer:** Format? (Empfehlung: fortlaufend über PostgreSQL-Sequence, `<Jahr>-<6 Stellen>`, z. B. `2026-000123`; Hinweis: Nummer verrät Bestellvolumen. Optionen: Sequence / Zufallscode)
- **Eigene bestehende Sperre:** Käufer startet Bestellung erneut, obwohl eigene läuft? (Empfehlung: höchstens eine laufende Bestellung (`in_bestellung`) je Customer bzw. je Gast-Session (Bestell-ID in Session); Neustart gibt die alte frei und erzeugt neue. Abgebrochene Gast-Session ohne Abbruch: Sperre läuft nach 30 min ab. Optionen: Empfehlung / 409)
- **Warenkorb-Anzeige gesperrt – Summe:** Zählt fremd gesperrte Ware in die Summe? (Empfehlung: Flag `gesperrt`, Position bleibt in Summe (Sperre ist temporär); Bestellstart liefert 409 mit Liste. Optionen: zählt / zählt nicht / Position `verfuegbar = false`)
- **Ablauf technisch:** Wie endet eine abgelaufene Bestellung? (Empfehlung: lazy – Sperre per `lockedUntil` wirkungslos, Status wird bei nächstem Zugriff gesetzt; zusätzlich Console-Command für Aufräumen, Aufruf per externem Cron, kein Scheduler (nicht im Tech-Stack). Optionen: nur lazy / lazy + Command)
- **Admin „freigeben“:** Wirkung und Fehlerfälle? (Empfehlung: hebt Sperre aller Waren der betroffenen Bestellung auf, Bestellung `abgebrochen`; Ware nicht gesperrt → 409; Ware unbekannt/gelöscht → 404. Optionen: ganze Bestellung / nur diese Ware)
- **Rate Limiting / Missbrauch:** Käufer kann Waren sperren und blockieren (DoS). (Empfehlung: Bestellstart 5 / h je Customer (API) und 5 / h je IP für Gast (Web); `abschliessen` 5 / h je IP bzw. Customer; Gast-Limiter hier konfiguriert, angewendet im Web-Controller (Epic 2); Limit Waren siehe eigene Frage. Optionen: wie Empfehlung / andere Werte)
- **DSGVO/Aufbewahrung:** Wie lange Gastdaten und Bestelldaten? (Empfehlung: abgeschlossene Bestellungen gesetzlich aufbewahren (rechtlich klären), kein Auto-Löschen in dieser Story; Personendaten entstehen nur bei Abschluss, nicht bei abgebrochenen/abgelaufenen Bestellungen. Optionen: wie Empfehlung / Löschkonzept eigene Story)
- **Bestellungen einsehen:** Customer und Gast? (Empfehlung: nicht in dieser Story; Bestätigungsmail enthält alle Infos; `GET /api/v1/me/bestellungen` als eigene Story E1-F10; Gast-Einsicht später. Optionen: wie Empfehlung / Customer-Liste in dieser Story)
