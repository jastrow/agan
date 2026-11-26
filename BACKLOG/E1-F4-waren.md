---
id: E1-F4
titel: Waren – Entities mit gemeinsamen Stammdaten (Beispiel Smartphone)
epic: E1
status: promptready
voraussetzungen:
  - E1-F1
  - E1-F2
---

# E1-F4: Waren – Entities mit gemeinsamen Stammdaten (Beispiel Smartphone)

## User Story
Als Betreiber des Warenkorb-Systems will ich Waren (Einzelstücke) aus wiederverwendbaren Stammdaten (Warentyp, Hersteller, Modell, Version, Farbe) zusammensetzen. Nutzen: gemeinsame Elemente nur einmal gepflegt, nicht je Gerät wiederholt; Grundlage für Katalog (E1-F5) und Warenkorb.

## Aufgaben

### 1. Umfang
- [ ] Nur Backend (Symfony): Entities, Migration, Testdaten
- [ ] Beispiel-Warentyp: Smartphone
- [ ] Weitere Warentypen ohne Umbau (Typ ist Daten, kein Code)
- [ ] Typabhängige Zusatzfelder über `Eigenschaft` / `Eigenschaftswert` (Abschnitt 3)
- [ ] Keine Rollen, kein Admin
- [ ] Keine API (→ `E1-F5-katalog-api.md`), kein Bestand, kein Bild, kein Warenkorb
- [ ] Datenpflege nur über Foundry-Fixtures/Seed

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

## Akzeptanzkriterien
- Beispielware (Smartphone / Apple / iPhone / 13 pro max / Obsidian / Sehr gut) anlegbar und aus DB vollständig lesbar, inkl. Preis (Cent), Beschreibung, Speicher
- Zwei Waren derselben Version referenzieren denselben `Version`-Datensatz (gleiche ID); gleiches für Farbe, Modell, Hersteller, Warentyp
- Namensänderung eines gemeinsamen Elements wirkt in allen referenzierenden Waren
- Zustand nur aus 5 definierten Stufen; anderer Wert nicht speicherbar
- Pflichtreferenz oder Preis fehlt → Ware nicht speicherbar
- Preis < 0 → nicht speicherbar; Preis 0 speicherbar
- Doppelter Eintrag (gleicher Name, gleicher Kontext) → abgelehnt (Constraint)
- Zweiter Warentyp (z. B. Laptop) mit eigenen `Eigenschaft`-Definitionen ohne Codeänderung anlegbar
- Pflicht-`Eigenschaft` ohne Wert, falscher Datentyp oder `Eigenschaft` eines fremden Warentyps → Ware nicht speicherbar
- Soft-gelöschtes Stammdatum: bestehende Ware weiter lesbar; neue Ware damit nicht speicherbar
- `eingestelltAm` gesetzt, `locked` und `verkauft` Default false
- `verkauft` = true ohne `verkauftAm` oder `kaeufer` → nicht speicherbar; `verkauft` = false mit `kaeufer` → nicht speicherbar
- Gleichzeitige Änderung derselben Ware: zweiter Schreibvorgang scheitert (Revision)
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
- Datenpflege → später per Admin, nicht in dieser Story; hier nur Fixtures
- API → lesende API ja, aber ausgelagert nach E1-F5
- Schnitt → F4 = Entities + Testdaten, F5 = Katalog-API (lesend); Grund: typabhängige Felder machen F4 groß, API getrennt testbar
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

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

keine

## Developer-Prompt
```text
Ziel: Entities, Migration, Foundry-Factories für Waren laut Datei (Abschnitte 2–5). Keine API.

Vorgaben:
- Customer-Entity aus E1-F2 vorhanden: `kaeufer` darauf referenzieren.
- Zeit über Symfony Clock.
- Soft-Delete-Prüfung "neue Ware darf gelöschte Stammdaten nicht referenzieren" per Validator-Constraint, nicht per Doctrine-Filter (bestehende Waren müssen gelöschte Stammdaten weiter lesen).
- Ware-Validierung (Eigenschaften, Verkauft-Konsistenz) als Klassen-Constraints.
- Enum-Spaltentypen für Zustand und Datentyp.

Ablauf: Skill `feature-umsetzen`.
```
