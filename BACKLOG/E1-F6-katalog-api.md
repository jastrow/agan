---
id: E1-F6
titel: Katalog-API – öffentliches Lesen von Waren und Stammdaten
epic: E1
status: promptready
voraussetzungen:
  - E1-F5a
  - E1-F4
---

# E1-F6: Katalog-API – öffentliches Lesen von Waren und Stammdaten

## User Story
Als Besucher (ohne Login) will ich Waren und Stammdaten über die API lesen. Nutzen: Produktkatalog für Frontend (Epic 2) und Warenkorb.

## Aufgaben

### 1. Endpoints (`/api/v1`, öffentlich, kein JWT)
- [ ] `GET /api/v1/waren`: Liste, paginiert (`page`, `limit`; Default 20, max. 100)
- [ ] `GET /api/v1/waren/{id}`: Detail inkl. Warentyp, Hersteller, Modell, Version, Farbe, Zustand, Preis (Cent), Beschreibung, `eingestelltAm`, `locked`, `verkauft`, Zusatzfelder (`eigenschaften`: Name, Wert, Einheit)
- [ ] Lesende Endpoints für Stammdaten (Liste, Detail): Warentypen, Hersteller, Modelle, Versionen, Farben
- [ ] Soft-gelöschte Datensätze nicht in Liste, Detail → 404
- [ ] Waren-Liste: nur `verkauft` = false
- [ ] Waren-Detail: verkaufte Ware → 200, `verkauft` = true
- [ ] `kaeufer`, `verkauftAm`, `revision`, `geaendertAm` nie in der Antwort
- [ ] Antwort per Serializer-Gruppen + DTOs, Fehler als Problem Details
- [ ] Firewall: Pfade ohne Authentifizierung zugänglich
- [ ] Admin-JWT auf diesen Lese-Routen akzeptiert: gleiche Antwort wie öffentlich; Admin-Token darf nicht zu 401 führen
- [ ] Customer-JWT auf diesen Routen ebenfalls kein 401 (gleiche Antwort)
- [ ] OpenAPI-Doku (`nelmio/api-doc-bundle`)

### 2. Filter und Sortierung (Waren-Liste)
- [ ] Filter (Query, UUID): `warentyp`, `hersteller`, `modell`; kombinierbar (UND)
- [ ] Sortierung `sort`: `eingestelltAm_desc` (Default), `preis_asc`, `preis_desc`
- [ ] Ungültige Parameter (keine UUID, unbekannter `sort`, `page`/`limit` außerhalb Grenzen) → 422 Problem Details

## Akzeptanzkriterien
- Listen und Detail ohne JWT mit HTTP 200
- Unbekannte oder gelöschte ID → 404 Problem Details
- Pagination funktioniert, Grenzen validiert (422 bei ungültigen Parametern)
- Filter liefern nur passende Waren; Kombination wirkt als UND
- Sortierung nach Preis auf-/absteigend und Standard (neueste zuerst) korrekt
- Verkaufte Ware fehlt in Liste, Detail liefert 200 mit `verkauft` = true
- Soft-gelöschte Ware fehlt in Liste, Detail → 404
- Bestehende Ware mit soft-gelöschtem Stammdatum: Detail 200, Stammdatum weiter enthalten
- Antwort enthält weder `kaeufer` noch `verkauftAm`
- Admin-JWT auf Katalog-Routen → 200, Antwort identisch zur öffentlichen (kein 401, keine Admin-Felder)
- Customer-JWT auf Katalog-Routen → 200
- Ungültiges oder abgelaufenes Token auf Katalog-Routen: Verhalten festgelegt und getestet (siehe Entscheidungen)
- Funktionstests je Endpoint
- PHPUnit, PHPStan (Level 8), PHPCS (PSR-12) grün

## Entscheidungen
- Lesende API öffentlich → aus Antworten zu E1-F5 (Option B)
- Schreibende API: nicht in dieser Story, Admin später
- PO-Entscheidung Filter: Option A (Warentyp, Hersteller, Modell); Zustand/Preisbereich später
- PO-Entscheidung Sortierung: Option B (Standard neueste zuerst, Preis auf-/absteigend)
- PO-Entscheidung Stammdaten-Endpoints: Option A (eigene Listen/Details, nötig für Filterwerte)
- PO-Entscheidung verkaufte Waren: nicht in Liste, Detail weiter abrufbar (Verweis aus Warenkorb/Bestellung); Feld `verkauft` aus E1-F5
- PO-Entscheidung: `locked` in Antwort sichtbar, Ware bleibt in Liste
- PO-Entscheidung: Käuferdaten (Datenschutz) nie öffentlich
- User-Vorgabe 2026-11-26: Admin darf alle API-Routen nutzen; Lese-Routen akzeptieren Admin-JWT (gleiche Antwort wie öffentlich)
- PO-Entscheidung: Admin-Sicht mit gelöschten/verkauften Daten nur über `/api/v1/admin` (E1-F5b), nicht hier
- PO-Entscheidung: ungültiges/abgelaufenes Token auf öffentlichen Routen → 401 (Standardverhalten, nicht zu Anonym degradiert)

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

keine

## Developer-Prompt
```text
Ziel: öffentliche, lesende Katalog-API laut Datei auf Basis der Entities aus E1-F5a.

Vorgaben:
- Risiko: Customer-Authenticator (JWT) liefert für Admin-Token (unbekannter User) 401. Lösung klären (`symfony_architect`): z. B. eigene Firewall für Katalog-Pfade mit Provider-Kette Customer+Admin oder Chain-Provider; Admin-/Customer-Trennung auf `/me` und `/admin` bleibt (401).
- Keine Rollen, keine Voter.
- Controller + DTOs, keine API Platform; Fehler wie in E1-F2 (Problem Details).
- Query-Parameter per `#[MapQueryString]` + Validator (422).
- Firewall `api`: Katalog-Pfade als PUBLIC_ACCESS; Health-Endpoint als Vorbild.
- Listen-Abfragen ohne N+1 (Joins/Fetch-Join auf Version, Modell, Hersteller, Warentyp, Farbe, Eigenschaftswerte).
- Soft-Delete-Filter in Repository-Abfragen, nicht global.

Ablauf: Skill `feature-umsetzen`.
```
