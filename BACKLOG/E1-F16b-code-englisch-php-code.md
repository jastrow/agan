---
id: E1-F16b
titel: PHP-Code, Tests, Config und Datenbank ins Englische
epic: E1
status: promptready
voraussetzungen:
  - E1-F16a
---

# E1-F16b: PHP-Code, Tests, Config und Datenbank ins Englische

## User Story
Als Entwickler will ich PHP-Code, Tests, Config und Schema englisch benannt haben. Nutzen: einheitliche Codebasis ohne Misch-Sprache.

## Aufgaben
### 1. `src/`
- [ ] Namespaces, Klassen, Interfaces, Traits, Enums (inkl. Fälle), Methoden, Properties, Variablen, Exceptions nach Mapping aus F16a
- [ ] Dateinamen/Verzeichnisse passend zu Klassen
- [ ] Kommentare/PHPDoc ins Englische
### 2. `tests/`
- [ ] Klassen, Methoden, Testdaten, Foundry-Factories, Codeception-Acceptance umbenennen
### 3. `config/`
- [ ] Services, Routennamen, Security, Serializer-Gruppen umbenennen
- [ ] URL-Pfade und JSON-Feldnamen unverändert lassen (Übergang; Umbenennung in F16c/F16d), z. B. per `#[SerializedName]`
### 4. Datenbank
- [ ] Entities: Tabellen- und Spaltennamen englisch (Tabelle `orders` statt reserviertes `order`)
- [ ] Bestehende Migrationen löschen, eine neue Initial-Migration aus den Entities erzeugen
- [ ] Datenbank neu aufsetzen (Dev und Test), keine Datenübernahme
### 5. Absicherung
- [ ] Reine Umbenennung, kein Verhalten ändern
- [ ] Grep deutscher Bezeichner in `src/`, `tests/`, `config/` ohne Treffer, ausgenommen UI-Texte, URL-Pfade, JSON-Felder

## Akzeptanzkriterien
- Kein deutscher Bezeichner in `src/`, `tests/`, `config/` (Klassen, Methoden, Properties, Variablen, Routennamen, Dateinamen); Ausnahme: UI-Texte, URL-Pfade, JSON-Felder
- Alle Umbenennungen entsprechen dem Mapping aus F16a
- Genau eine Migration, Schema aus leerer DB erzeugbar, Tabellen/Spalten englisch
- Keine inhaltlichen Testanpassungen außer Namen
- `composer test`, `composer stan`, `composer cs` grün

## Entscheidungen
- Keine Daten-Migration (siehe E1-F16) → Initial-Migration neu statt `RENAME`
- Externe Schnittstellen (URLs, JSON) bleiben in dieser Story stabil

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

keine

## Developer-Prompt
```text
Ziel: PHP-Code, Tests, Config, Entities/Schema englisch nach Mapping aus glossar.md (F16a).
Vorab: F16a muss finished und Mapping freigegeben sein. Risiko: Serializer-Gruppen, Routennamen, Twig-Referenzen auf Routen/Klassen brechen; Templates dafür minimal anpassen (nur Verweise).
Vorgabe: IDE-/rector-artiges Vorgehen in kleinen Schritten, je Schritt Gates. JSON/URLs stabil halten.
Ablauf: Skill feature-umsetzen.
```
