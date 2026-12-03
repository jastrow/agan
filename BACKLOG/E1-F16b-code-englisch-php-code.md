---
id: E1-F16b
titel: PHP-Code, Tests, Config und Datenbank ins Englische
epic: E1
status: mergerequest
voraussetzungen:
  - E1-F16a
---

# E1-F16b: PHP-Code, Tests, Config und Datenbank ins Englische

## User Story
Als Entwickler will ich PHP-Code, Tests, Config und Schema englisch benannt haben. Nutzen: einheitliche Codebasis ohne Misch-Sprache.

## Aufgaben
### 1. `src/`
- [ ] Namespaces, Klassen, Interfaces, Traits, Enums (Case-Namen), Methoden, Properties, Variablen, Exceptions nach Mapping aus F16a
- [ ] DTO-Properties (Request, Response, Query) englisch
- [ ] FormData-Properties und Form-Kindnamen intern englisch
- [ ] Dateinamen/Verzeichnisse passend zu Klassen
- [ ] Kommentare/PHPDoc ins Englische
### 2. `tests/`
- [ ] Klassen, Methoden, Testdaten, Foundry-Factories, Codeception-Acceptance umbenennen
- [ ] Tests inhaltlich unverändert (nur Namen)
### 3. `config/` und `templates/`
- [ ] Services, Security, Serializer-Gruppen umbenennen
- [ ] Alle Routennamen (Web und API) englisch
- [ ] URL-Pfade unverändert (API-Pfade F16c, Web-URLs F16d)
- [ ] Twig-Variablen und Render-Context-Keys englisch; Templates nur dafür und für Verweise auf Routen/Klassen anpassen
### 4. Übergangsmittel (Außenschnittstelle stabil)
- [ ] `#[SerializedName('deutsch')]` an allen DTO-Properties (Request, Response, Query)
- [ ] Validator-Feldnamen in `violations[].field` bleiben deutsch (über `SerializedName`)
- [ ] HTML-Formularnamen/-IDs stabil: `getBlockPrefix()` mit altem Namen, Feldname deutsch mit `property_path` o. ä.
- [ ] Enum-Backing-Werte (DB und API, z. B. `sehr_gut`, `in_bestellung`, `ganzzahl`, `herr`) bleiben deutsch; nur Case-Namen englisch
- [ ] Problem-Type-URI-Werte bleiben; Case-Namen englisch
### 5. Datenbank
- [ ] Entities: Tabellen- und Spaltennamen englisch (Tabelle `orders` statt reserviertes `order`)
- [ ] Bestehende Schema-Migrationen löschen, genau eine neue Initial-Migration aus den Entities erzeugen
- [ ] Drei Daten-Migrationen bleiben separat mit späterem Zeitstempel als die Schema-Migration: `Version20261129160000` (Demo-Stammdaten/Waren), `Version20261129170000` (Demo-Customer), `Version20261130120000` (Umstellung Demo-Customer)
- [ ] SQL der Daten-Migrationen auf englische Tabellen/Spalten umschreiben; Werte unverändert
- [ ] Datenbank neu aufsetzen (Dev und Test), keine Datenübernahme
### 6. Absicherung
- [ ] Reine Umbenennung, kein Verhalten ändern
- [ ] Vorher/Nachher-Vergleich: Testanzahl und Assertions, Routen (Methode + Pfad), normalisierter OpenAPI-Dump, DB-Spalten
- [ ] Wegwerf-Werkzeuge für Vergleiche unter gitignored `var/f16b/` (nicht committen)
- [ ] Grep deutscher Bezeichner in `src/`, `tests/`, `config/` ohne Treffer, Ausnahmen siehe AK

## Akzeptanzkriterien
- Kein deutscher Bezeichner in `src/`, `tests/`, `config/` (Klassen, Methoden, Properties, Variablen, Routennamen, Dateinamen)
- Erlaubt deutsch nur: Strings auf der Leitung (`SerializedName`-Werte, Formular-HTML-Namen, Enum-Werte, Problem-URIs, URL-Pfade), UI-Texte, Validator-Meldungen, Demo-Daten-Werte
- Alle Umbenennungen entsprechen dem Mapping aus F16a
- Genau eine Schema-Migration (+ 3 Demo-Daten-Migrationen), Schema aus leerer DB erzeugbar, Tabellen/Spalten englisch
- Alle Routennamen englisch, Routen (Methode + Pfad) vor/nach identisch
- OpenAPI-Dump (normalisiert) und `violations[].field` vor/nach identisch
- Testanzahl und Assertions vor/nach gleich
- Keine inhaltlichen Testanpassungen außer Namen
- `composer test`, `composer stan`, `composer cs` grün

## Entscheidungen
- Keine Daten-Migration (siehe E1-F16) → Initial-Migration neu statt `RENAME`
- Eine Schema-Migration; Demo-Daten-Migrationen separat, SQL englisch, Werte bleiben
- Enum-Backing-Werte und Problem-Type-URI-Werte bleiben deutsch in F16b → Umstellung in F16c
- Alle Routennamen englisch in F16b; Pfade bleiben (API F16c, Web F16d)
- Intern alles englisch (DTO-, FormData-Properties, Form-Kindnamen, Twig-Variablen); außen stabil per `#[SerializedName]`, `getBlockPrefix()`, `property_path`
- Externe Schnittstellen (URLs, JSON, HTML-Formularnamen) bleiben in dieser Story stabil

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

keine

## Developer-Prompt
```text
Ziel: PHP-Code, Tests, Config, Entities/Schema englisch nach Mapping aus glossar.md (F16a).
Vorab: F16a muss finished und Mapping freigegeben sein. Risiko: Serializer-Gruppen, Routennamen, Twig-Referenzen auf Routen/Klassen/Variablen brechen; Templates dafür minimal anpassen.
Vorgabe: Kleine Schritte, je Schritt Gates. Außenschnittstelle stabil (SerializedName, Formular-Blockprefix/property_path, Enum-Werte, Pfade). Vorher/Nachher-Vergleich siehe Aufgabe 6; Werkzeuge nur unter var/f16b/.
Ablauf: Skill feature-umsetzen.
```
