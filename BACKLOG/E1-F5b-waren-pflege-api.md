---
id: E1-F5b
titel: Waren – Pflege-API (CRUD) für Admin
epic: E1
status: mergerequest
voraussetzungen:
  - E1-F4
  - E1-F5a
---

# E1-F5b: Waren – Pflege-API (CRUD) für Admin

## User Story
Als Admin will ich Stammdaten und Waren über eine REST-API vollständig pflegen (Liste, Detail, Anlegen, Ändern, Soft-Löschen). Nutzen: Datenpflege ohne Fixtures/Code; Grundlage für Katalog (E1-F6) und Warenkorb.

## Aufgaben

### 1. Grundsätze
- [ ] REST unter `/api/v1/admin`, eigene Controller + DTOs, keine API Platform
- [ ] Zugriff nur mit Admin-JWT; Admin-Firewall aus E1-F4 (`^/api/v1/admin`), keine Rollen, keine Voter
- [ ] Ressourcen: `warentypen`, `hersteller`, `modelle`, `versionen`, `farben`, `eigenschaften`, `waren`
- [ ] Je Ressource volles CRUD: `GET` Liste, `GET /{id}` Detail, `POST`, `PUT /{id}`, `DELETE /{id}`
- [ ] Ein Controller je Ressource mit 5 Actions (Liste, Detail, Anlegen, Ändern, Löschen)
- [ ] `POST` → 201 + `Location`; `PUT` → 200; `DELETE` → 204 (Soft Delete)
- [ ] Kein Undelete, kein physisches Löschen
- [ ] Eingabe per `#[MapRequestPayload]` / `#[MapQueryString]` + Validator, Fehler als Problem Details wie E1-F2
- [ ] Nicht Teil der Request-DTOs: `eingestelltAm`, `geaendertAm` (serverseitig), `locked`, `verkauft`, `verkauftAm`, `kaeufer` (Warenkorb-Logik, später); `revision` nur als Konfliktprüfung
- [ ] `locked`, `verkauft`, `verkauftAm` oder `kaeufer` im Request → 422 Problem Details, Feldfehler in `violations`, Ware unverändert (Mass Assignment, OWASP API3)
- [ ] Ohne Authentifizierung → 401; Customer-JWT → 401 (Admin-Firewall, Customer-UUID dem Admin-Provider unbekannt)
- [ ] OpenAPI-Doku (`nelmio/api-doc-bundle`), Gruppe „Admin“
- [ ] Zeit über Symfony Clock (`geaendertAm`)

### 2. Lesen (Liste, Detail)
- [ ] Liste je Ressource paginiert: `page` (Default 1), `limit` (Default 20, max. 100); ungültig → 422
- [ ] Antwort Liste: `items`, `page`, `limit`, `total`
- [ ] Query `geloescht` (bool, Default `false`): `false` → nur aktive; `true` → nur gelöschte Einträge
- [ ] Alle Antworten enthalten `geloeschtAm` (null bei aktiven)
- [ ] Detail einer soft-gelöschten Ressource → 200 mit `geloeschtAm`; unbekannte ID → 404
- [ ] Referenzen in Antworten als UUID plus Name (z. B. Modell: `herstellerId`, `herstellerName`)
- [ ] Sortierung fix: Stammdaten nach Name aufsteigend; Waren nach `eingestelltAm` absteigend
- [ ] Waren-Liste: zusätzlicher optionaler Filter `verkauft` (bool); ohne Filter verkaufte und unverkaufte Waren
- [ ] Verkaufte Waren in Liste und Detail sichtbar
- [ ] Waren-Antworten (Liste und Detail) enthalten Version, Farbe, Warentyp, Hersteller, Modell, Zustand, Preis (Cent), Beschreibung, `eigenschaftswerte` (Eigenschaft-UUID, Name, Wert, Einheit), `eingestelltAm`, `geaendertAm`, `revision`, `locked`, `verkauft`, `verkauftAm`, `kaeufer` (Customer-UUID)
- [ ] Listen ohne N+1 (Fetch-Joins)

### 3. Schreiben Stammdaten
- [ ] `warentypen`, `hersteller`, `farben`: Feld Name
- [ ] `modelle`: Name, `herstellerId`, `warentypId`
- [ ] `versionen`: Name, `modellId`
- [ ] `eigenschaften`: `warentypId`, Name, Datentyp, Einheit, Pflicht
- [ ] Referenzen per UUID im Body
- [ ] Referenz auf soft-gelöschtes oder unbekanntes Stammdatum → 422, einheitliche Meldung „Unbekannt oder gelöscht.“ am Feld
- [ ] Doppelter Name im Kontext (Regeln aus E1-F5a) → 422 Problem Details
- [ ] Gleichzeitiges Anlegen mit gleichem Namen (DB-Unique greift nach bestandener Prüfung) → 409 `/problems/concurrent-modification`
- [ ] Soft Delete eines Stammdatums mit bestehenden Waren erlaubt; Waren bleiben unverändert lesbar
- [ ] Änderung der Zuordnung (z. B. Modell wechselt Hersteller) → 422; nur Name änderbar, bei `Eigenschaft` zusätzlich Einheit, Pflicht
- [ ] `Eigenschaft`-Datentyp nur änderbar, solange keine `Eigenschaftswert` existiert, sonst 409

### 4. Schreiben Waren
- [ ] `POST /api/v1/admin/waren`: Version, Farbe, Zustand, Preis (Cent), Beschreibung, `eigenschaftswerte` (Liste Eigenschaft-UUID + Wert) → 201 + `Location`
- [ ] `PUT /api/v1/admin/waren/{id}`: ersetzt Felder und `eigenschaftswerte` komplett; Body enthält `revision` → 200
- [ ] `DELETE /api/v1/admin/waren/{id}`: Soft Delete → 204
- [ ] Validierung laut E1-F5a (Pflicht-Eigenschaft, Datentyp, Eigenschaft passt zum Warentyp, Preis ≥ 0, Zustand aus Enum, keine gelöschten Stammdaten) → 422
- [ ] Preis > `100_000_000` Cent (1 Mio. €) → 422
- [ ] Ganzzahl-Eigenschaftswert außerhalb Int32-Bereich → 422
- [ ] Leerer/Whitespace-Textwert erfüllt Pflicht-Eigenschaft nicht → 422
- [ ] `revision` im Body ≠ aktuelle Revision → 409 `/problems/revision-conflict`
- [ ] `OptimisticLockException` beim Flush → gleiches Mapping (409 `/problems/revision-conflict`)
- [ ] Verkaufte Ware ändern oder löschen → 409
- [ ] Gesperrte Ware (`locked = true`) bleibt änderbar und löschbar (409 nur bei `verkauft`)
- [ ] `geaendertAm`: Verkaufen/Sperren setzen es nicht (Verhalten E1-F5a beibehalten)
- [ ] Soft-gelöschte oder unbekannte ID bei `PUT`/`DELETE` → 404

## Akzeptanzkriterien
- Je Ressource funktionieren Liste, Detail, Anlegen, Ändern, Soft-Löschen (Funktionstests je Endpoint)
- Liste: Default 20, `limit` > 100 oder `page` < 1 → 422; Antwort enthält `total`
- Liste Default ohne gelöschte; `?geloescht=true` nur gelöschte
- Detail gelöschter Ressource → 200 mit `geloeschtAm` ≠ null; unbekannte ID → 404
- `PUT`/`DELETE` auf gelöschte oder unbekannte ID → 404
- Verkaufte Ware in Admin-Liste und Detail sichtbar; Filter `verkauft` wirkt
- Beispielware (inkl. Speicher 256 GB) komplett über API anlegbar; Detailantwort enthält alle Felder aus Abschnitt 2
- Zweiter Warentyp mit eigenen Eigenschaften über API anlegbar, ohne Codeänderung
- Ungültige Eingaben (Pflichtfeld, Preis < 0, Zustand, Eigenschaft fremder Warentyp, Datentyp, Duplikat, gelöschte Referenz, Zuordnungsänderung) → 422 Problem Details
- Preis > `100_000_000` Cent → 422
- Ganzzahl-Wert außerhalb Int32 → 422; leerer/Whitespace-Textwert bei Pflicht-Eigenschaft → 422
- Referenz unbekannt oder gelöscht → 422 mit Meldung „Unbekannt oder gelöscht.“ am Feld (kein Unterschied nach außen)
- Veraltete `revision` → 409 `/problems/revision-conflict` (auch bei `OptimisticLockException`)
- Gleichzeitiges Anlegen gleicher Name → 409 `/problems/concurrent-modification`; reguläres Duplikat → 422
- Verkaufte Ware ändern/löschen → 409
- Gesperrte, nicht verkaufte Ware änder-/löschbar
- `Eigenschaft`-Datentyp ändern bei vorhandenen Werten → 409
- Customer-JWT auf Admin-Endpoints → 401; ohne Token → 401
- `locked`, `verkauft`, `verkauftAm`, `kaeufer` im Request → 422 mit Feldfehler in `violations`, Ware unverändert
- Admin-Antworten enthalten `locked`, `verkauft`, `verkauftAm`, `kaeufer` (Customer-UUID)
- OpenAPI enthält alle Admin-Waren-Endpoints
- PHPUnit, PHPStan (Level 8), PHPCS (PSR-12) grün

## Entscheidungen
- Schreibende API ja, Pflege nur durch Admin (eigene Benutzergruppe, E1-F4) → User-Vorgabe
- Admin = keine Rolle am Customer, keine Rollenhierarchie → User-Vorgabe
- Volles CRUD je Ressource inkl. `GET` Liste/Detail → User-Vorgabe 2026-11-26
- Customer-JWT auf Admin-Endpoints → 401 statt 403 (eigene Admin-Firewall; 403 würde Rollen/Voter voraussetzen)
- PO-Entscheidung: Pfadpräfix `/api/v1/admin/...`
- PO-Entscheidung: `PUT` (Vollersatz) statt `PATCH`
- PO-Entscheidung: Löschen = Soft Delete über `DELETE`, kein Undelete
- PO-Entscheidung: Optimistic Locking per `revision` im Body, Konflikt → 409
- PO-Entscheidung: verkaufte Ware nicht änderbar/löschbar (409)
- PO-Entscheidung: Warenkorb-Felder nicht über API setzbar; im Request → 422 (statt ignorieren) → User-Entscheidung
- PO-Entscheidung: Pagination wie E1-F6 (`page`/`limit`, Default 20, max. 100); Listenformat `items`/`page`/`limit`/`total`
- PO-Entscheidung: gelöschte Einträge in Listen nur per `geloescht=true` (zeigt ausschließlich gelöschte), Default aktive
- PO-Entscheidung: `GET /{id}` einer gelöschten Ressource → 200 mit `geloeschtAm` (Änderung gegenüber früherem „gelöscht → 404“); `PUT`/`DELETE` bleiben 404
- PO-Entscheidung: verkaufte Waren in Admin-Liste und Detail sichtbar; optionaler Filter `verkauft`
- PO-Entscheidung: feste Sortierung in Admin-Listen (Name aufsteigend bzw. `eingestelltAm` absteigend), kein `sort`-Parameter
- PO-Entscheidung: keine weiteren Filter in Admin-Listen (Katalogfilter nur in E1-F6)
- User-Entscheidung 2026-11-27: Preis-Obergrenze 1 Mio. € = `100_000_000` Cent; darüber → 422
- User-Entscheidung 2026-11-27: gesperrte Ware (`locked`) für Admin änderbar/löschbar; 409 nur bei `verkauft`
- User-Entscheidung 2026-11-27: Anlegen-Race (TOCTOU, DB-Unique) → 409 `/problems/concurrent-modification`; reguläres Duplikat → 422
- User-Entscheidung 2026-11-27: unbekannte und gelöschte Referenz → einheitlich „Unbekannt oder gelöscht.“ am Feld (422)
- User-Entscheidung 2026-11-27: ein Controller je Ressource mit 5 Actions statt `__invoke`-Controller je Action (Regel in `.claude/skills/best-practice/SKILL.md`)
- Review E1-F5a: Int32-Grenze, Whitespace-Textwert, `revision-conflict`-Mapping inkl. `OptimisticLockException`, `geaendertAm` unverändert bei Verkaufen/Sperren → als Aufgaben/AK aufgenommen
- Voraussetzung E1-F6 entfällt: Pflege-API unabhängig vom Katalog
- Später (Warenkorb-Story): Admin-Aktion „Sperre aufheben“ (z. B. `POST /api/v1/admin/waren/{id}/freigeben`)

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

keine

## Developer-Prompt
```text
Ziel: Admin-CRUD-API `/api/v1/admin` für alle Waren-Ressourcen (Liste, Detail, POST, PUT, DELETE) laut Datei, auf Basis der Entities aus E1-F5a.

Vorgaben:
- Voraussetzung E1-F4 (Admin) muss umgesetzt sein; Pflege-API hinter der Admin-Firewall, keine eigene Zugriffslogik, keine Rollen.
- Controller + DTOs, keine API Platform; Fehler als Problem Details wie E1-F2.
- Request-DTOs: Warenkorb-Felder (`locked`, `verkauft`, `verkauftAm`, `kaeufer`) nicht setzbar, im Request → 422 (Mass Assignment).
- Soft-Delete-Filter in Repository-Abfragen, nicht global; Admin-Detail ignoriert den Filter (gelöscht → 200), PUT/DELETE nicht (→ 404).
- Gemeinsame Basis für Listen/Pagination nutzen, nicht je Ressource duplizieren; Pagination-Parameter mit E1-F6 wiederverwendbar halten.
- Optimistic Locking per `revision`, Konflikt → 409.

Ablauf: Skill `feature-umsetzen`.
```
