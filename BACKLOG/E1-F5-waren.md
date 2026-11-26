---
id: E1-F5
titel: Waren – Entities mit gemeinsamen Stammdaten (Beispiel Smartphone) und Pflege-API
epic: E1
status: promptready
voraussetzungen:
  - E1-F1
  - E1-F2
  - E1-F4
---

# E1-F5: Waren – Entities mit gemeinsamen Stammdaten (Beispiel Smartphone) und Pflege-API

## User Story
Als Betreiber des Warenkorb-Systems will ich Waren (Einzelstücke) aus wiederverwendbaren Stammdaten (Warentyp, Hersteller, Modell, Version, Farbe) zusammensetzen und über eine schreibende REST-API pflegen (Admin, eigene Benutzergruppe, siehe E1-F4). Nutzen: gemeinsame Elemente nur einmal gepflegt, nicht je Gerät wiederholt; Datenpflege ohne Fixtures/Code; Grundlage für Katalog (E1-F6) und Warenkorb.

## Aufgaben

### 1. Umfang
- [ ] Nur Backend (Symfony): Entities, Migration, Testdaten, schreibende Pflege-REST-API
- [ ] Beispiel-Warentyp: Smartphone
- [ ] Weitere Warentypen ohne Umbau (Typ ist Daten, kein Code)
- [ ] Typabhängige Zusatzfelder über `Eigenschaft` / `Eigenschaftswert` (Abschnitt 3)
- [ ] Keine Rollen, keine Rollenhierarchie; Admin = eigene Benutzergruppe unabhängig von Customer (`E1-F4-admin.md`, vorab umgesetzt); Pflege-API nutzt Admin-Firewall aus E1-F4
- [ ] Pflege-API: REST unter `/api/v1/admin`, eigene Controller + DTOs, keine API Platform; schreibend: Anlegen, Ändern, Soft-Löschen
- [ ] Lesende öffentliche Katalog-API nicht Teil dieser Story → `E1-F6-katalog-api.md`; keine Änderung an F6-Endpoints
- [ ] Kein Wiederherstellen (Undelete), kein physisches Löschen, kein Bestand, kein Bild, kein Warenkorb
- [ ] Testdaten über Foundry-Fixtures/Seed zusätzlich zur API

### 2. Entities
- [ ] Alle IDs UUID (`symfony/uid`)
- [ ] `Warentyp` (Beispiel: Smartphone)
- [ ] `Hersteller` (Beispiel: Apple)
- [ ] `Modell` (Beispiel: iPhone): gehört zu `Hersteller` und `Warentyp`
- [ ] `Version` (Beispiel: 13 pro max): gehört zu `Modell`
- [ ] `Farbe` (Beispiel: Obsidian): nur Name, kein Hex, frei mit jeder `Version` kombinierbar
- [ ] `Zustand`: PHP-Enum, 5 feste Stufen: Neu / Sehr gut / Gut / Akzeptabel / Defekt
- [ ] `Ware` = Einzelstück: Referenz auf `Version`, `Farbe`; Felder `Zustand`, Preis, Beschreibung
- [ ] Hersteller und Warentyp einer `Ware` nur über `Version` → `Modell` ableitbar (keine Kopie)
- [ ] Preis: Integer in Cent, EUR fix, kein Währungsfeld, Preis ≥ 0 (0 erlaubt)
- [ ] Beschreibung: Text, je Einzelstück
- [ ] Gemeinsames Element in mehreren Waren referenzierbar, genau ein Datensatz
- [ ] Soft Delete: Feld Löschzeitpunkt (nullable) an `Warentyp`, `Hersteller`, `Modell`, `Version`, `Farbe`, `Eigenschaft`, `Ware`; kein physisches Löschen
- [ ] Gelöschte Stammdaten: in bestehenden Waren weiter referenziert und lesbar; neue `Ware` darf sie nicht referenzieren
- [ ] Pflichtfelder, Längen, Eindeutigkeit per Constraint + Unique-Constraint in DB (Name je Kontext: Hersteller global, Modell je Hersteller+Warentyp, Version je Modell, Farbe global, Warentyp global, Eigenschaft je Warentyp)
- [ ] Doctrine-Migration

### 3. Typabhängige Zusatzfelder
- [ ] `Eigenschaft`: gehört zu `Warentyp`; Felder Name, Datentyp (PHP-Enum: Text / Ganzzahl), Einheit (nullable, z. B. GB), Pflicht (bool)
- [ ] `Eigenschaftswert`: gehört zu `Ware` und `Eigenschaft`; Wert je Datentyp (nullable Spalten `wertText`, `wertGanzzahl`)
- [ ] Unique: je `Ware` und `Eigenschaft` max. ein `Eigenschaftswert`
- [ ] Validierung: `Eigenschaft` muss zum `Warentyp` der Ware gehören; Wert passt zum Datentyp; Pflicht-`Eigenschaft` ohne Wert → Ware nicht speicherbar
- [ ] Beispiel Smartphone: `Eigenschaft` Speicher (Ganzzahl, Einheit GB, Pflicht)

### 4. Verkaufs- und Warenkorb-Felder an `Ware`
- [ ] `eingestelltAm`: Zeitpunkt, Pflicht, per Clock gesetzt
- [ ] `geaendertAm`: Zeitpunkt, bei Änderung aktualisiert
- [ ] `locked`: bool, Default false; gesetzt wenn Ware im Kaufvorgang blockiert oder in Bearbeitung
- [ ] `verkauft`: bool, Default false
- [ ] `verkauftAm`: Zeitpunkt, nullable
- [ ] `kaeufer`: Referenz auf `Customer` (UUID), nullable
- [ ] Konsistenz: `verkauft` = true → `verkauftAm` und `kaeufer` Pflicht; `verkauft` = false → beide leer
- [ ] `revision`: Integer, Doctrine-Versionsfeld (Optimistic Locking gegen gleichzeitigen Kauf)
- [ ] Soft-gelöschter `Customer` als `kaeufer`: Referenz bleibt, Ware bleibt lesbar

### 5. Testdaten
- [ ] Foundry-Factories je Entity
- [ ] Beispielware: Smartphone, Apple, iPhone, 13 pro max, Obsidian, Sehr gut, Speicher 256 GB, Preis und Beschreibung

### 6. Pflege-API: Grundsätze
- [ ] Nicht Teil der Request-DTOs: `eingestelltAm`, `geaendertAm` (serverseitig), `locked`, `verkauft`, `verkauftAm`, `kaeufer` (Warenkorb-Logik, später); `revision` nur als Konfliktprüfung
- [ ] `locked`, `verkauft`, `verkauftAm` oder `kaeufer` im Request mitgeschickt → 422 Problem Details, Feldfehler in `violations`, Ware unverändert
- [ ] Grund: Mass Assignment (OWASP API3); Zustand nur über fachliche Vorgänge
- [ ] Eingabe per `#[MapRequestPayload]` + Validator, Fehler als Problem Details wie E1-F2
- [ ] Unbekannte oder gelöschte ID → 404
- [ ] Ohne Authentifizierung → 401, mit Customer-JWT → 401 (eigene Admin-Firewall aus E1-F4; Customer-UUID dem Admin-Provider unbekannt)
- [ ] OpenAPI-Doku (`nelmio/api-doc-bundle`), Admin-Endpoints separat gruppiert
- [ ] Zeit über Symfony Clock (`geaendertAm`)

### 7. Pflege-API: Endpoints Stammdaten (Pfadpräfix `/api/v1/admin`)
- [ ] Je Ressource `warentypen`, `hersteller`, `modelle`, `versionen`, `farben`: `POST` (201 + `Location`), `PUT /{id}` (200), `DELETE /{id}` (204, Soft Delete)
- [ ] `eigenschaften` (gehört zu Warentyp): `POST`, `PUT /{id}`, `DELETE /{id}` mit Feldern Name, Datentyp, Einheit, Pflicht
- [ ] Referenzen (z. B. Modell → Hersteller, Warentyp; Version → Modell) per UUID im Body
- [ ] Referenz auf soft-gelöschtes oder unbekanntes Stammdatum → 422
- [ ] Doppelter Name im Kontext (Regeln aus Abschnitt 2) → 422 Problem Details
- [ ] Soft Delete eines Stammdatums mit bestehenden Waren erlaubt; Waren bleiben unverändert lesbar
- [ ] Änderung der Zuordnung (z. B. Modell wechselt Hersteller) → nicht erlaubt, 422; nur Name änderbar bzw. bei `Eigenschaft` Einheit, Pflicht; Datentyp nur änderbar, solange keine `Eigenschaftswert` existiert, sonst 409

### 8. Pflege-API: Endpoints Waren
- [ ] `POST /api/v1/admin/waren`: Version, Farbe, Zustand, Preis (Cent), Beschreibung, `eigenschaftswerte` (Liste Eigenschaft-UUID + Wert) → 201 + `Location`
- [ ] `PUT /api/v1/admin/waren/{id}`: ersetzt Felder und `eigenschaftswerte` komplett; Body enthält `revision` → 200
- [ ] `DELETE /api/v1/admin/waren/{id}`: Soft Delete → 204
- [ ] Validierung laut Abschnitte 2–3 (Pflicht-Eigenschaft, Datentyp, Eigenschaft passt zum Warentyp, Preis ≥ 0, Zustand aus Enum, keine gelöschten Stammdaten) → 422
- [ ] `revision` im Body ≠ aktuelle Revision (Optimistic Locking) → 409 Problem Details
- [ ] Verkaufte Ware ändern oder löschen → 409
- [ ] Soft-gelöschte Ware ändern oder löschen → 404
- [ ] Admin-Antworten (Detail, Liste der Pflege-API) enthalten zusätzlich `revision`, `locked`, `verkauft`, `verkauftAm`, `kaeufer` (Customer-UUID)

## Akzeptanzkriterien
- Beispielware (Smartphone / Apple / iPhone / 13 pro max / Obsidian / Sehr gut) anlegbar und aus DB vollständig lesbar, inkl. Preis (Cent), Beschreibung, Speicher
- Zwei Waren derselben Version referenzieren denselben `Version`-Datensatz (gleiche ID); gleiches für Farbe, Modell, Hersteller, Warentyp
- Namensänderung eines gemeinsamen Elements wirkt in allen referenzierenden Waren
- Zustand nur aus 5 definierten Stufen; anderer Wert nicht speicherbar
- Pflichtreferenz oder Preis fehlt → Ware nicht speicherbar
- Preis < 0 → nicht speicherbar; Preis 0 speicherbar
- Doppelter Eintrag (gleicher Name, gleicher Kontext) → abgelehnt (Constraint)
- Zweiter Warentyp (z. B. Laptop) mit eigenen `Eigenschaft`-Definitionen ohne Codeänderung anlegbar (auch per API)
- Pflicht-`Eigenschaft` ohne Wert, falscher Datentyp oder `Eigenschaft` eines fremden Warentyps → Ware nicht speicherbar
- Soft-gelöschtes Stammdatum: bestehende Ware weiter lesbar; neue Ware damit nicht speicherbar
- `eingestelltAm` gesetzt, `locked` und `verkauft` Default false
- `verkauft` = true ohne `verkauftAm` oder `kaeufer` → nicht speicherbar; `verkauft` = false mit `kaeufer` → nicht speicherbar
- Gleichzeitige Änderung derselben Ware: zweiter Schreibvorgang scheitert (Revision)
- API: je Ressource Anlegen, Ändern, Soft-Löschen funktional (Funktionstests je Endpoint)
- API: Beispielware (inkl. Speicher 256 GB) komplett über API anlegbar; Detailantwort der Pflege-API enthält alle Felder
- API: Zweiter Warentyp mit eigenen Eigenschaften über API anlegbar, ohne Codeänderung
- API: Ungültige Eingaben (Pflichtfeld, Preis < 0, Zustand, Eigenschaft fremder Warentyp, Datentyp, Duplikat, gelöschte Referenz) → 422 Problem Details
- API: Veraltete `revision` → 409
- API: Verkaufte Ware ändern/löschen → 409
- API: Customer-JWT auf Admin-Endpoints → 401; ohne Token → 401
- API: `locked`, `verkauft`, `verkauftAm`, `kaeufer` im Request → 422 Problem Details mit Feldfehler in `violations`, Ware unverändert
- API: Admin-Antworten (Detail/Liste) enthalten `locked`, `verkauft`, `verkauftAm`, `kaeufer` (Customer-UUID) lesbar
- Migration vorhanden, Schema in sync
- PHPUnit, PHPStan (Level 8), PHPCS (PSR-12) grün

## Entscheidungen
- Gemeinsame Elemente → eigene Entities, per Referenz zur Ware zusammengesetzt
- Beispielwerte → Smartphone, Apple, iPhone, 13 pro max, Obsidian, Sehr gut
- Version ↔ Hersteller → Version gehört zu Hersteller, Warentyp via Version (Option A)
- Modellname → zusätzliche Entity `Modell` („iPhone“) zwischen Hersteller und Version; Modell trägt Hersteller + Warentyp
- Zustand → PHP-Enum, Stufen Neu / Sehr gut / Gut / Akzeptabel / Defekt (Vorschlagswerte übernommen)
- Zustand-Ebene → nur Einzelstücke; Zustand, Preis, Beschreibung je `Ware`
- Farbe → nur Name, frei kombinierbar, kein Hex
- Weitere Eigenschaften → Speicher, Preis, Beschreibung ja; Bestand nein (nur Einzelstücke); kein Bild
- Weitere Warentypen → typabhängige Zusatzfelder jetzt
- API → lesende öffentliche API in E1-F6; schreibende Pflege-API in dieser Story → User-Vorgabe 2026-11-26 (zusammengeführt aus früherer Pflege-API-Story)
- Schreibende API ja, Pflege nur durch Admin (eigene Benutzergruppe unabhängig von Customer, E1-F4) → User-Vorgabe
- Zugriffsschutz der Pflege-API bis Admin existiert → Option A: Admin (E1-F4) wird vorher umgesetzt; E1-F4 in `voraussetzungen`; Pflege-API nutzt Admin-Firewall → User-Vorgabe
- Admin = keine Rolle am Customer, keine Rollenhierarchie → User-Vorgabe
- Customer-JWT auf Admin-Endpoints → 401 statt 403 (eigene Admin-Firewall, Customer unbekannt im Admin-Provider; 403 würde Rollen/Voter voraussetzen)
- Löschen → Soft Delete
- Typabhängige Zusatzfelder → Option A: Entity `Eigenschaft` je Warentyp + Entity `Eigenschaftswert` je Ware
- Preis → Option B: EUR fix, Preis ≥ 0
- Verfügbarkeit → Felder an `Ware`: `eingestelltAm`, `locked`, `verkauft`, `verkauftAm`, `kaeufer`, plus Ergänzungen für Warenkorb
- PO-Entscheidung: `kaeufer` ist Referenz auf `Customer` (UUID), nicht int; Customer-IDs sind UUID
- PO-Entscheidung: `kaeufer` und `verkauftAm` nur zusammen mit `verkauft` = true
- PO-Entscheidung: Ergänzungen `geaendertAm` und `revision` (Optimistic Locking); Preis-Snapshot gehört in Warenkorbposition, nicht an `Ware`
- PO-Entscheidung: `Eigenschaftswert` mit zwei nullable Spalten (`wertText`, `wertGanzzahl`); `Eigenschaft` ebenfalls Soft Delete
- PO-Entscheidung: Beispiel `Eigenschaft` Speicher = Ganzzahl, GB, Pflicht
- PO-Entscheidung: `locked` hier nur als Feld; Sperr-Logik (wer, wie lange) kommt mit Warenkorb
- PO-Entscheidung: Pfadpräfix `/api/v1/admin/...`, damit Admin-Firewall per Pfad greift und F6-Pfade öffentlich bleiben
- PO-Entscheidung: `PUT` (Vollersatz) statt `PATCH`
- PO-Entscheidung: Löschen über API = Soft Delete über `DELETE`, kein Undelete
- PO-Entscheidung: Optimistic Locking per `revision` im Body, Konflikt → 409
- PO-Entscheidung: verkaufte Ware nicht änderbar/löschbar (409)
- PO-Entscheidung: Warenkorb-Felder (`locked`, `verkauft`, `verkauftAm`, `kaeufer`) nicht über API setzbar; im Request → 422 (statt ignorieren) → User-Entscheidung
- Voraussetzung E1-F6 (Katalog) entfällt: Pflege-API ist unabhängig vom Katalog (Lesen der Ergebnisse über Pflege-API-Antworten)
- Später (Warenkorb-Story): Admin-Aktion „Sperre aufheben“ (z. B. `POST /api/v1/admin/waren/{id}/freigeben`)
- Später (Warenkorb-Story): `locked` → `lockedUntil`/`lockedBy` prüfen
- Später: `verkauft` setzt nur der Bestellvorgang; `kaeufer`/`verkauftAm` ggf. an Bestellung verlagern

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

keine

## Developer-Prompt
```text
Ziel: Waren-Entities, Migration, Foundry-Testdaten und schreibende Pflege-API `/api/v1/admin` laut Datei.

Vorgaben:
- Voraussetzung E1-F4 (Admin) muss umgesetzt sein; Pflege-API hinter der Admin-Firewall aus E1-F4, keine eigene Zugriffslogik, keine Rollen.
- Controller + DTOs, keine API Platform; Fehler als Problem Details wie E1-F2.
- Request-DTOs: Warenkorb-Felder (`locked`, `verkauft`, `verkauftAm`, `kaeufer`) nicht setzbar, im Request → 422 (Mass Assignment).
- Optimistic Locking per Doctrine-Versionsfeld `revision`, Konflikt → 409.
- Soft-Delete-Filter in Repository-Abfragen, nicht global.

Ablauf: Skill `feature-umsetzen`.
```
