---
id: E1-F8
titel: Warenkorb – Ware hinzufügen, entfernen, leeren, anzeigen (Customer in DB, Gast in Session)
epic: E1
status: finished
voraussetzungen:
  - E1-F2
  - E1-F5a
  - E1-F6
---

# E1-F8: Warenkorb – Ware hinzufügen, entfernen, leeren, anzeigen (Customer in DB, Gast in Session)

## User Story
Als Käufer (angemeldeter Customer oder Gast) will ich Waren in meinen Warenkorb legen, daraus entfernen, den Warenkorb leeren und ansehen. Nutzen: Auswahl sammeln und Gesamtpreis sehen, Grundlage für Bestellung (E1-F9) und Web-Frontend (Epic 2).

## Aufgaben

### 1. Umfang
- [ ] Nur Backend (Symfony), kein Frontend: keine Twig-Seiten, keine Templates (Epic 2)
- [ ] Customer-Warenkorb: DB, REST-API unter `/api/v1`, JWT (Firewall `api`), keine Rollen
- [ ] Customer-Warenkorb überlebt Logout und Gerätewechsel
- [ ] Gast-Warenkorb: Symfony-Session (serverseitig, Firewall `main`, Web); kein Gast-Warenkorb in der DB
- [ ] API komplett stateless: keine Session lesen, anlegen oder schreiben; `/me/warenkoerbe` und API-Login nutzen keine Session
- [ ] Keine Gast-API-Routen: JSON-API befüllt den Session-Gast-Warenkorb nie
- [ ] Gast-Warenkorb bei reinen API-Clients hält der Client; keine Übernahme beim API-Login (kein `wareIds`, keine Session-Quelle)
- [ ] Übernahme Session → DB-Warenkorb nur beim Web-Login (Login-Listener, Abschnitt 8)
- [ ] Nicht in dieser Story: Web-Seiten, Warenkorb-Anzeige im Header, Turbo/Stimulus, Formular-Login-Seite, Firewall `main` (Epic 2, `roadmap.md`)
- [ ] Keine Bestellung (E1-F9; `verkauft` setzt nur der Bestellvorgang, E1-F5a)
- [ ] Keine Sperre (`locked`) setzen/auswerten/anzeigen: E1-F9
- [ ] Kein Editieren von Positionen (Einzelstücke, keine Menge)
- [ ] Preis-Snapshot in Warenkorbposition (DB und Session), nicht an `Ware` (E1-F5a)
- [ ] Beträge Integer in Cent, EUR fix; Berechnung nur im Backend, Anzeige in EUR macht das Frontend
- [ ] Nicht umsetzen: Admin-Sicht auf Warenkörbe (nice to have, später)

### 2. Operationen
- [ ] Ware hinzufügen (idempotent: bereits vorhanden → keine Änderung, kein Fehler)
- [ ] Position entfernen
- [ ] Warenkorb leeren
- [ ] Warenkorb anzeigen
- [ ] Übernahme von Session-Positionen in den Customer-Warenkorb (nur Web-Login)

### 3. Application-Services (wiederverwendbar)
- [ ] Domänenlogik (Hinzufügen-Regeln, Limit 50, Verfügbarkeit, Summe) in Application-Service, ohne HTTP-/Session-Bezug
- [ ] API-Controller und späterer Web-Controller (Epic 2) rufen dieselben Services
- [ ] Service `Übernahme`: nimmt Customer + Liste Session-Positionen (je Position: Ware-ID, Preis-Snapshot, Zeitpunkt hinzugefügt), wendet Regeln wie Hinzufügen an, liefert Ergebnis
- [ ] Ergebnis: `uebernommen: [wareId]`, `abgelehnt: [{wareId, grund}]`
- [ ] Gründe: `nicht_gefunden` (unbekannt und soft-gelöscht gleich), `verkauft`, `limit`
- [ ] Bereits im DB-Warenkorb vorhandene Ware zählt als `uebernommen`, DB-Position bleibt unverändert (kein Duplikat, Snapshot nicht überschrieben)
- [ ] Limit: Session-Positionen der Reihe nach übernehmen, bis 50 Positionen erreicht; Rest `abgelehnt` mit Grund `limit`
- [ ] Übernommene Position behält Session-Snapshot und Session-Zeitpunkt; Abweichung zum aktuellen Preis bleibt in der Anzeige sichtbar
- [ ] Nutzer von `Übernahme`: Web-Login-Listener (Abschnitt 8)
- [ ] Ergebnis-Objekt unabhängig vom Transport (Web-Hinweis baut der Aufrufer)

### 4. Datenmodell Customer-Warenkorb (Entwurf)
- [ ] Entity `Warenkorb`: genau einer je `Customer` (Unique), UUID, beim ersten Hinzufügen automatisch angelegt
- [ ] Entity `Warenkorbposition`: gehört zu `Warenkorb`, Referenz auf `Ware`, Preis-Snapshot (Cent), Zeitpunkt hinzugefügt (Clock)
- [ ] Unique: je `Warenkorb` und `Ware` max. eine Position
- [ ] Max. 50 Positionen je Warenkorb
- [ ] Kein Ablauf von Warenkorb/Positionen
- [ ] Keine neuen Felder an `Ware` (Sperr-Felder kommen mit E1-F9)
- [ ] Doctrine-Migration, Foundry-Factories

### 5. Verfügbarkeit und Preis
- [ ] Ware darf in mehreren Warenkörben liegen; Konflikt erst bei Bestellung (E1-F9)
- [ ] Hinzufügen: unbekannte oder soft-gelöschte `Ware` → 404; `verkauft` → 409; gesperrte Ware (`locked`) → erlaubt
- [ ] Position „nicht verfügbar“ (Flag `verfuegbar = false`), wenn Ware verkauft oder soft-gelöscht
- [ ] `locked` hat in dieser Story keine Wirkung auf Anzeige und Summe
- [ ] Nicht verfügbare Position bleibt sichtbar mit Flag, zählt nicht in Summe
- [ ] Summe = Summe der Preis-Snapshots verfügbarer Positionen (Cent)
- [ ] Preis-Snapshot bleibt bei späterer Preisänderung; Anzeige liefert `aktuellerPreis` und Flag bei Abweichung
- [ ] Sperre setzen, 30-min-Ablauf, Optimistic Locking, Anzeige „von anderer Bestellung gesperrt“: E1-F9

### 6. Konto-Löschung
- [ ] Customer-Soft-Delete (E1-F2) → Warenkorb leeren
- [ ] Sperren freigeben: E1-F9

### 7. API / Doku (Customer-Warenkorb)
- [ ] Routen (ersetzt durch E1-F15; nur eigener Warenkorb über JWT-Customer, kein Voter):
  - `GET /api/v1/me/warenkoerbe` – Liste (E1-F15); `GET /api/v1/me/warenkoerbe/{id}` – anzeigen
  - `POST /api/v1/me/warenkoerbe` – Warenkorb anlegen (idempotent, E1-F15)
  - `POST /api/v1/me/warenkoerbe/{id}/positionen` – hinzufügen (Body: `wareId`); neu → 201, bereits vorhanden → 200
  - `DELETE /api/v1/me/warenkoerbe/{id}/positionen/{positionId}` – entfernen; fremde/unbekannte ID → 404
  - `DELETE /api/v1/me/warenkoerbe/{id}` – leeren (löscht Warenkorb nicht)
  - Alte Pfade (`/me/warenkoerbe/positionen`, `DELETE /me/warenkoerbe`) entfernt
- [ ] API-Login (E1-F2) bleibt unverändert: Body, Antwort `{token, refreshToken}`, keine Session
- [ ] DTOs + Serializer-Gruppen, Fehler als Problem Details (E1-F2)
- [ ] Ungültige `wareId` → 422; unbekannt → 404; 51. Position → 409 Problem Details
- [ ] Unbestätigter/gelöschter Customer → 401 (wie E1-F2)
- [ ] OpenAPI-Doku (`nelmio/api-doc-bundle`)
- [ ] Funktionstests je Endpoint

### 8. Gast-Warenkorb in der Session und Web-Login-Merge
- [ ] Service `SessionWarenkorb`: hinzufügen, entfernen, leeren, anzeigen auf Symfony-Session (via `RequestStack`/`SessionInterface`)
- [ ] Session speichert je Position: Ware-ID, Preis-Snapshot (Cent), Zeitpunkt hinzugefügt
- [ ] Anzeige/Summe in Session wie DB: Summe aus Snapshots verfügbarer Positionen, `aktuellerPreis` + Abweichungs-Flag
- [ ] Gleiche Regeln wie Customer-Warenkorb: idempotent, Limit 50, 404/409 beim Hinzufügen, Verfügbarkeits-Flag
- [ ] Session übersteht Login (Session-Migration; Attribute bleiben erhalten)
- [ ] Login-Listener (`LoginSuccessEvent`, nur Firewall `main`): Session-Warenkorb → DB-Warenkorb über Service `Übernahme`, danach Session-Warenkorb leeren
- [ ] Übernahme-Fehler brechen den Login nicht ab; Ergebnis steht für Hinweis im Web bereit (z. B. Flash-Message, Anzeige Epic 2)
- [ ] Abgelehnte Waren (`nicht_gefunden`, `verkauft`, `limit`) → Hinweis nach Login mit Grund je Ware
- [ ] Tests auf Service-/Integrationsebene (Session-Mock, Event manuell dispatcht); keine Web-Seiten
- [ ] Firewall `main` legt E1-F8 nicht an; Listener greift real erst mit Epic 2
- [ ] Befüllt wird der Session-Warenkorb nur von Web-Controllern (Epic 2); keine Gast-API-Routen

## Akzeptanzkriterien
- Ware hinzufügen (API): Position im Warenkorb, Preis-Snapshot = aktueller Preis der `Ware`, HTTP 201
- Gleiche Ware erneut hinzufügen: keine zweite Position, kein Fehler, HTTP 200
- Position entfernen: nicht mehr im Warenkorb; fremde Position-ID → 404
- Warenkorb leeren: keine Positionen mehr
- Warenkorb anzeigen: Positionen, Preis je Position, Summe (Cent)
- Summe = Snapshots verfügbarer Positionen
- Verkaufte/gelöschte Ware: Position sichtbar mit Flag `verfuegbar = false`, nicht in Summe
- Gesperrte (`locked`) Ware: Position verfügbar, zählt in Summe
- Preisänderung der `Ware`: Snapshot unverändert, `aktuellerPreis` und Abweichungs-Flag in Anzeige
- Hinzufügen verkaufter Ware → 409; gelöschte/unbekannte Ware → 404; ungültige UUID → 422
- 51. Position → 409; Warenkorb bleibt unverändert
- Service `Übernahme` ohne HTTP-/Session-Abhängigkeit testbar (Unit-/Integrationstest)
- `Übernahme`: DB-Position erhält Session-Snapshot und Session-Zeitpunkt; Abweichung zum aktuellen Preis in Anzeige sichtbar
- `Übernahme`: bereits vorhandene Ware ohne Duplikat, DB-Snapshot unverändert, Ergebnis `uebernommen`
- `Übernahme`: unbekannte/gelöschte Ware → `abgelehnt` Grund `nicht_gefunden`; verkaufte → `verkauft`; gesperrte (`locked`) Ware übernommen
- `Übernahme` bei Überschreiten 50: Reihenfolge der Session-Positionen, bis 50 übernommen, Rest `abgelehnt` Grund `limit`
- `SessionWarenkorb`: hinzufügen, entfernen, leeren, anzeigen mit denselben Regeln; Position mit Preis-Snapshot; nichts in der DB
- Session-Warenkorb: Preisänderung der `Ware` → `aktuellerPreis` und Abweichungs-Flag, Snapshot unverändert
- Session-Warenkorb überlebt Login (Session-Migration)
- Web-Login (`LoginSuccessEvent`, Firewall `main`): Session-Waren im DB-Warenkorb (Regeln wie Hinzufügen), Session-Warenkorb danach leer
- Web-Login: Übernahme-Fehler → Login bleibt erfolgreich; Ergebnis mit `abgelehnt` und Grund für Hinweis verfügbar
- API-Login unverändert: Antwort `{token, refreshToken}`, keine Session angelegt, kein `Set-Cookie`, Session-Warenkorb nicht berührt
- Customer-Soft-Delete leert Warenkorb
- Ohne gültiges Customer-JWT → HTTP 401 Problem Details
- Fremder Warenkorb nicht les- oder änderbar
- PHPUnit, PHPStan (Level 8), PHPCS (PSR-12) grün

## Entscheidungen
- Ein aktiver Warenkorb je Customer, beim ersten Hinzufügen automatisch angelegt → bestätigt
- Beträge Integer in Cent, EUR fix → aus E1-F5a
- Preis-Snapshot in Warenkorbposition, nicht an `Ware` → aus E1-F5a / `roadmap.md`
- Waren sind Einzelstücke (kein Bestand) → aus E1-F5a
- Warenkorb-Felder (`locked`, `verkauft`, `verkauftAm`, `kaeufer`) nie per Admin-Request setzbar → aus E1-F5b
- Kein Rollen-Konzept; Zugriff = als Customer angemeldet → aus E1-F2
- Fehlerformat Problem Details (RFC 9457), API-Pfad `/api/v1` → aus E1-F2
- Editieren von Positionen → verworfen (kein Editieren im Warenkorb)
- Verfügbarkeit/Reservierung → keine Sperre im Warenkorb; Sperre nur in der Bestellung (E1-F9), 30 min, danach Unlock und Bestellvorgang beendet → User 2026-11-28
- Ware in fremdem Warenkorb/gesperrt → Hinzufügen erlaubt, Konflikt später
- Ware verkauft/soft-gelöscht → Hinzufügen 409/404; bestehende Position mit Flag „nicht verfügbar“, nicht in Summe
- Dieselbe Ware zweimal → idempotent
- Preis-Snapshot → bleibt; Abweichung im Warenkorb anzeigen
- Summe → serverseitig nur in Cent; Frontend zeigt EUR
- Summe aus Preis-Snapshot oder aktuellem Preis? → Snapshot, Abweichung nur als Hinweis (User 2026-11-27)
- Warenkorb leeren → ja (ursprünglich `DELETE /api/v1/me/warenkoerbe`, ersetzt durch E1-F15: `DELETE /api/v1/me/warenkoerbe/{id}`)
- Ablauf → kein Ablauf, max. 50 Positionen
- Limit 50: 51. Hinzufügen → 409 Problem Details (User 2026-11-27)
- Statuscode idempotent → neu 201, vorhanden 200 (User 2026-11-27)
- Routen → wie Vorschlag (Pfade ersetzt durch E1-F15); fremde Position-ID → 404 ohne Voter
- Optimistic Locking/Lock-Konflikte → nur bei der Bestellung, nicht im Warenkorb
- Customer-Soft-Delete → Warenkorb leeren (Sperren freigeben mit E1-F9)
- Admin-Sicht auf Warenkörbe → notiert, nicht umsetzen (nice to have); Admin greift zunächst nicht in Warenkörbe ein
- Admin-Aktion „Sperre aufheben“ (`POST /api/v1/admin/waren/{id}/freigeben`) → E1-F9
- Sperre-Felder → E1-F9, nicht in E1-F8; Sperre hängt an Bestellung, nicht am Customer (User 2026-11-27)
- Anzeige „von anderer Bestellung gesperrt“ → E1-F9; E1-F8 wertet `locked` nicht aus
- Admin darf Preis nicht ändern, wenn Ware `locked` oder gelöscht → eigene Story `E1-F5c-admin-preis-sperre.md` (E1-F5b bleibt `finished`; gelöscht → `PUT` schon 404) (User 2026-11-27)
- Gäste im Web-Frontend → Warenkorb in der Symfony-Session (serverseitig, Firewall `main`); Session übersteht Login (Session-Migration); kein Gast-Warenkorb in der DB (User 2026-11-27)
- Customer → Warenkorb in der DB, überlebt Logout/Gerätewechsel (User 2026-11-27)
- Web-Login → Session-Warenkorb wird in den DB-Warenkorb gemischt (Regeln wie Hinzufügen: idempotent, Limit 50, verkauft/gelöscht/unbekannt überspringen), danach Session-Warenkorb leeren (User 2026-11-27)
- API (stateless, JWT) → keine Session für `/me/warenkoerbe`; Gast-Warenkorb bei reinen API-Clients hält der Client (User 2026-11-27)
- Umfang E1-F8 → kompletter Warenkorb: Session-Warenkorb (Gast) und DB-Warenkorb (Customer) inkl. Übernahme Session → DB beim Web-Login; Web-Seiten/Templates bleiben Epic 2 → User 2026-11-28
- Login-Umfang → nur Web-Login-Merge in E1-F8, Service `Übernahme` (wiederverwendbar) → User 2026-11-28 (API-Login-Übernahme entfällt, siehe unten)
- Wording → „Checkout“/„Bezahlung“ heißen überall „Bestellung“ → User 2026-11-28
- Session-Abgrenzung / Abhängigkeit E2-F1 → E1-F8 hängt nicht von E2-F1 ab; `SessionWarenkorb`-Service + Login-Listener (`LoginSuccessEvent`, Firewall `main`), getestet mit Session-Mock und manuell dispatchtem Event; Firewall `main`, Routen, Templates, Header: Epic 2 → User 2026-11-28
- Preis im Session-Warenkorb → Snapshot auch in der Session; dient der späteren Anzeige einer Preisänderung → User 2026-11-28
- Session-Übernahme beim API-Login entfallen? → entfällt; API komplett stateless, nur Web-Login übernimmt aus der Session (User 2026-11-28; ersetzt Entscheidungen „API-Login übernimmt aus Gast-Warenkorb“, „Stateless-Firewall + Session lesen / Spike“, „CSRF/Cookie beim API-Login“)
- `wareIds` im Login → entfällt bestätigt; Daten kommen beim Login ausschließlich aus der Session (Web-Login) → User 2026-11-28
- Login-Feldname → entfällt (kein Body-Feld) → User 2026-11-28
- Snapshot bei Übernahme → Session-Snapshot (und Session-Zeitpunkt) wird in DB-Position übernommen; Service nimmt je Position Ware-ID + Snapshot + Zeitpunkt → User 2026-11-28 (wie Empfehlung)
- Überschreiten 50 bei Übernahme → Session-Positionen der Reihe nach bis 50, Rest `abgelehnt` Grund `limit`; Login ok → User 2026-11-28 (wie empfohlen)
- Ergebnis der Übernahme → `uebernommen: [wareId]`, `abgelehnt: [{wareId, grund}]`; Gründe `nicht_gefunden`, `verkauft`, `limit`; vorhandene Ware zählt `uebernommen`; Web-Hinweis (Flash, Anzeige Epic 2); API-Login-Antwort bleibt `{token, refreshToken}` → User 2026-11-28 (wie empfohlen, nur Web)
- Nicht verfügbare Waren bei Übernahme → Login bleibt erfolgreich, Hinweis nach Login mit Grund je Ware (Web: Flash/Anzeige Epic 2) → User 2026-11-28
- Wer befüllt den Session-Gast-Warenkorb? → nur Web-Controller (Firewall `main`, Epic 2); keine Gast-API-Routen; JSON-API schreibt nie Gast-Positionen in die Session (User 2026-11-28). Gründe: CSRF-Risiko bei cookie-basierten API-Routen; Bruch mit „API stateless“ (eigene Firewall mit Session unter `/api`); PHP-Session-Locking; Apps nutzen eher Header-Token; Frontend ist Twig
- Idee (später): kommt SPA/App, Gast-Routen und API-Login-Übernahme passend zum Client nachrüsten (SPA → Session, App → Header-Token); nicht in E1-F8
- Entfällt: Gast-Token, öffentliche Gast-Routen, Merge-Endpoint, Gast-Ablauf in der DB, Story E1-F8b, `wareIds` im Login, Session-Übernahme beim API-Login, Stateless-Spike
- Ware bereits enthalten → immer 200 ohne Änderung; „bereits vorhanden“ wird vor verkauft/gelöscht/Limit geprüft (konsistent zur Übernahme-Regel) → User 2026-11-28 (wie Empfehlung)
- Antwort POST (201/200) → kompletter Warenkorb (Positionen, Summe, Anzahl); kein Location-Header → User 2026-11-28
- Ware-Infos je Position → Kurzinfo (Hersteller, Modell, Version, Farbe, Zustand) in interner Ansicht (für Twig) und API-Antwort; Fetch-Join, kein N+1 → User 2026-11-28
- Neue Problem-Typen → `/problems/ware-nicht-gefunden` (404), `/problems/warenkorb-voll` (409) → User 2026-11-28
- Konto-Löschung (Customer-Soft-Delete) → nur Positionen löschen, Warenkorb-Zeile bleibt → User 2026-11-28
- Technischer Fehler bei Übernahme (Web-Login) → Session-Warenkorb bleibt erhalten, Fehler geloggt, Login läuft weiter → User 2026-11-28
- Exception `WareVerkauft` → von `App\Ware\Pflege` nach `App\Ware` verschieben; Imports aus E1-F5b anpassen → User 2026-11-28
- Abgelehnte Waren nach Web-Login → Flash `warenkorb_uebernahme_abgelehnt` (Liste wareId + grund); Anzeige legt Epic 2 fest → User 2026-11-28
- Feld `waehrung` in Antwort → entfällt (EUR fix) → User 2026-11-28
- Nebenläufigkeit → pessimistische Sperre auf Warenkorb-Zeile (`SELECT … FOR UPDATE`) + Unique-Constraints; kein `symfony/lock` → User 2026-11-28

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

keine

## Developer-Prompt
```text
Ziel: E1-F8 umsetzen: DB-Warenkorb (API /api/v1/me/warenkoerbe), SessionWarenkorb, Service Übernahme, Web-Login-Listener (nur Service-/Integrationsebene).
Vorgaben:
- Application-Services ohne HTTP-/Session-Bezug (außer SessionWarenkorb); Controller und Listener nur dünn.
- API bleibt stateless: keine Änderung am API-Login, keine Session-Nutzung unter /api.
- Firewall `main` existiert noch nicht (Epic 2): Listener per manuell dispatchtem LoginSuccessEvent mit Session-Mock testen; Listener auf Firewall `main` einschränken (firewallName).
- Übernahme: Session-Snapshot und -Zeitpunkt in DB-Position; Ergebnis uebernommen/abgelehnt (Gründe nicht_gefunden, verkauft, limit) siehe Aufgaben 3 und AK.
- Keine Berührung von Ware-Sperrfeldern (E1-F9); keine neuen Felder an Ware.
- Entscheidungen 2026-11-28 beachten: `WareVerkauft` nach `App\Ware` verschieben (Imports E1-F5b anpassen); Warenkorb-Zeile mit `FOR UPDATE` sperren; Fetch-Join für Ware-Kurzinfo; Flash `warenkorb_uebernahme_abgelehnt`.
Ablauf: Skill feature-umsetzen.
```
