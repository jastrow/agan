---
id: E1-F6
titel: Katalog-API – öffentliches Lesen von Waren und Stammdaten
epic: E1
status: mergerequest
voraussetzungen:
  - E1-F5a
  - E1-F4
---

# E1-F6: Katalog-API – öffentliches Lesen von Waren und Stammdaten

## User Story
Als Besucher (ohne Login) will ich Waren und Stammdaten über die API lesen. Nutzen: Produktkatalog für Frontend (Epic 2) und Warenkorb.

## Aufgaben

### 1. Endpoints (`/api/v1`, öffentlich, kein JWT)
- [ ] `GET /api/v1/waren`: Liste, paginiert (`page` max. 1000; `limit` Default 20, max. 100)
- [ ] `GET /api/v1/waren/{id}`: Detail inkl. Warentyp, Hersteller, Modell, Version, Farbe, Zustand, Preis (Cent), Beschreibung, `eingestelltAm`, `locked`, `verkauft`, Zusatzfelder (`eigenschaftswerte`: `eigenschaftId`, Name, Wert, Einheit)
- [ ] Lesende Endpoints für Stammdaten (Liste, Detail): Warentypen, Hersteller, Modelle, Versionen, Farben
- [ ] Stammdaten-Listen sortiert nach Name aufsteigend
- [ ] Soft-gelöschte Datensätze nicht in Liste, Detail → 404
- [ ] Stammdaten-Listen blenden nur eigene gelöschte Einträge aus (aktives Modell eines gelöschten Herstellers bleibt sichtbar)
- [ ] Waren-Liste und -Detail: Ware mit soft-gelöschtem Stammdatum bleibt sichtbar, Stammdatum wird mitgeliefert
- [ ] `eigenschaftswerte`: Werte gelöschter Eigenschaften bleiben enthalten
- [ ] Waren-Liste: nur `verkauft` = false
- [ ] Waren-Detail: verkaufte Ware → 200, `verkauft` = true
- [ ] `kaeufer`, `verkauftAm`, `revision`, `geaendertAm` nie in der Antwort
- [ ] Antwort per DTOs + Serializer-Gruppe `katalog`, Fehler als Problem Details
- [ ] Nur GET/HEAD öffentlich; POST/PUT/DELETE auf Katalog-Pfaden fallen unter die JWT-Firewall `api` (FirewallMap-Test); keine schreibende Route, keine Platzhalter-Routen → 405 Problem Details, nie 2xx
- [ ] Katalog-Lese-Routen ignorieren mitgesendetes Token komplett (gültig Customer/Admin, ungültig, abgelaufen, unbestätigter oder gelöschter Customer): Antwort identisch zu ohne Token, nie 401
- [ ] OpenAPI-Doku (`nelmio/api-doc-bundle`)

### 2. Filter und Sortierung
- [ ] Waren-Liste Filter (Query, UUID): `warentyp`, `hersteller`, `modell`; kombinierbar (UND)
- [ ] Waren-Liste Sortierung `sort`: `eingestelltAm_desc` (Default), `preis_asc`, `preis_desc`
- [ ] Stammdaten-Filter (Query, UUID): `modelle?hersteller=&warentyp=` (kombinierbar UND), `versionen?modell=`
- [ ] Warentypen, Hersteller, Farben: keine Filter
- [ ] Ungültige Parameter (keine UUID, unbekannter `sort`, `page`/`limit` außerhalb Grenzen, `page` > 1000) → 422 Problem Details
- [ ] Obergrenze `page` ≤ 1000 im gemeinsamen `PaginationQuery` (gilt auch für Admin-Listen)
- [ ] Unbekannte Query-Parameter ignorieren
- [ ] Filter-UUID ohne Treffer → 200 mit leerer Liste

## Akzeptanzkriterien
- Listen und Detail ohne JWT mit HTTP 200
- Unbekannte oder gelöschte ID → 404 Problem Details
- Pagination funktioniert, Grenzen validiert (422 bei ungültigen Parametern)
- `page` = 1000 → 200; `page` = 1001 oder sehr großer Wert → 422 Problem Details, nie 500; gilt auch für Admin-Listen
- Waren-Filter liefern nur passende Waren; Kombination wirkt als UND
- Sortierung nach Preis auf-/absteigend und Standard (neueste zuerst) korrekt
- Verkaufte Ware fehlt in Liste, Detail liefert 200 mit `verkauft` = true
- Soft-gelöschte Ware fehlt in Liste, Detail → 404
- Ware mit soft-gelöschtem Stammdatum: Liste und Detail 200, Stammdatum enthalten
- Stammdaten-Liste: gelöschter Eintrag fehlt, aktives Modell eines gelöschten Herstellers enthalten
- `modelle?hersteller=&warentyp=` und `versionen?modell=` filtern korrekt, Kombination UND
- Ungültige UUID im Filter → 422; UUID ohne Treffer → 200, leere Liste
- Unbekannter Query-Parameter hat keine Wirkung
- `eigenschaftswerte` enthalten `eigenschaftId`, Name, Wert, Einheit; Werte gelöschter Eigenschaften enthalten
- Antwort enthält weder `kaeufer` noch `verkauftAm`
- Katalog-GET mit Admin-JWT, Customer-JWT, ungültigem, abgelaufenem Token, unbestätigtem und gelöschtem Customer → jeweils gleiche Antwort wie ohne Token (200 bzw. 404), nie 401
- POST/PUT/DELETE auf Katalog-Pfaden fallen unter die JWT-Firewall `api` (FirewallMap-Test); solange keine schreibende Route existiert → 405 Problem Details, nie 2xx
- Funktionstests je Endpoint
- PHPUnit, PHPStan (Level 8), PHPCS (PSR-12) grün

## Entscheidungen
- Lesende API öffentlich → aus Antworten zu E1-F5 (Option B)
- Schreibende API: nicht in dieser Story, Admin später
- PO-Entscheidung Filter Waren: Option A (Warentyp, Hersteller, Modell); Zustand/Preisbereich später
- PO-Entscheidung Sortierung: Option B (Standard neueste zuerst, Preis auf-/absteigend)
- PO-Entscheidung Stammdaten-Endpoints: Option A (eigene Listen/Details, nötig für Filterwerte)
- PO-Entscheidung verkaufte Waren: nicht in Liste, Detail weiter abrufbar (Verweis aus Warenkorb/Bestellung); Feld `verkauft` aus E1-F5
- PO-Entscheidung: `locked` in Antwort sichtbar, Ware bleibt in Liste
- PO-Entscheidung: Käuferdaten (Datenschutz) nie öffentlich
- PO-Entscheidung: Admin-Sicht mit gelöschten/verkauften Daten nur über `/api/v1/admin` (E1-F5b), nicht hier
- Serializer-Gruppen → Option B: DTOs + Serializer-Gruppe `katalog`
- HTTP-Methoden → Option A: nur GET/HEAD öffentlich; POST/PUT/DELETE unter normaler JWT-Pflicht
- Token auf Katalog-Routen → Katalog ist öffentlich, Token wird komplett ignoriert (gültig, ungültig, abgelaufen, Customer unbestätigt/gelöscht, Admin): nie 401. Ersetzt frühere Entscheidungen „Admin-JWT akzeptiert“ und „ungültiges Token → 401“
- A1 → Ware mit soft-gelöschtem Stammdatum bleibt in Liste und Detail, Stammdatum wird mitgeliefert
- A2 → bestätigt: Stammdaten-Listen blenden nur eigene gelöschte Einträge aus
- A3 → geändert: Filter per ID auf Stammdaten-Listen (`modelle`: hersteller, warentyp; `versionen`: modell), aus Datenmodell (Modell→Hersteller/Warentyp, Version→Modell); sonst keine Filter; Sortierung Name aufsteigend
- A4 → geändert: `eigenschaftswerte` mit `eigenschaftId`, Name, Wert, Einheit; Werte gelöschter Eigenschaften bleiben
- A5 → bestätigt: unbekannte Query-Parameter ignoriert; Filter-UUID ohne Treffer → 200 leere Liste
- User-Entscheidung: AK „POST/PUT/DELETE ohne Token → 401“ ersetzt durch Firewall-Zuordnung (FirewallMap-Test) + 405 Problem Details. Grund: Router (Prio 32) läuft vor Firewall (Prio 8); ohne schreibende Route immer 405, mit oder ohne Token. Keine Platzhalter-Routen
- User-Entscheidung (Review): `page` max. 1000, größer → 422 Problem Details. Grund: sehr großer `page` führte zu 500 (Überlauf beim Offset). Gilt projektweit über gemeinsamen `PaginationQuery`, auch Admin-Listen
- User-Entscheidung (Review): Feld heißt `eigenschaftswerte` statt `eigenschaften`. Grund: einheitlich mit Admin-API (E1-F5b)

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

keine

## Developer-Prompt
```text
Ziel: öffentliche, lesende Katalog-API laut Datei auf Basis der Entities aus E1-F5a.

Vorgaben:
- Katalog-Lese-Routen (GET/HEAD) werten keine Authentifizierung aus; Token jeder Art wird ignoriert, nie 401. Lösung wählt `symfony_architect`. POST/PUT/DELETE auf diesen Pfaden bleiben JWT-geschützt.
- Trennung `/me` (nur Customer) und `/api/v1/admin` (nur Admin) bleibt unverändert.
- Keine Rollen, keine Voter.
- Controller + DTOs + Serializer-Gruppe `katalog`, keine API Platform; Fehler wie in E1-F2 (Problem Details).
- Query-Parameter per `#[MapQueryString]` + Validator (422).
- Listen-Abfragen ohne N+1 (Joins/Fetch-Join auf Version, Modell, Hersteller, Warentyp, Farbe, Eigenschaftswerte).
- Soft-Delete-Filter in Repository-Abfragen, nicht global; Stammdaten-Joins von Waren/Modellen ohne Soft-Delete-Filter.

Ablauf: Skill `feature-umsetzen`.
```
