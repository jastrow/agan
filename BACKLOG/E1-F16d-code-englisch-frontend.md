---
id: E1-F16d
titel: Templates, Assets, Web-URLs und Translation-Keys ins Englische
epic: E1
status: mergerequest
voraussetzungen:
  - E1-F16c
---

# E1-F16d: Templates, Assets, Web-URLs und Translation-Keys ins Englische

## User Story
Als Entwickler will ich Frontend-Code und Web-URLs englisch benannt haben. Nutzen: einheitliche Codebasis, konsistent zur API.

## Aufgaben
### 1. Templates
- [ ] Dateinamen, Variablen, Blocknamen, Formular-Namen englisch
- [ ] Übergangs-Formularnamen aus F16b entfernen (`getBlockPrefix`, deutsche Feldnamen); HTML-Namen/-IDs englisch
- [ ] Codeception-Selektoren auf neue HTML-Namen/-IDs anpassen
### 2. Assets
- [ ] Stimulus-Controller, JS-Variablen, CSS-Klassen eigener Herkunft englisch
### 3. Web-URLs
- [ ] Shop-/Admin-URLs englisch (z. B. `/warenkorb` → `/cart`), Übergangsmittel aus F16b entfernen
### 4. Übersetzungen
- [ ] Translation-Keys englisch, Werte (UI-Texte) deutsch
### 5. Absicherung
- [ ] Grep deutscher Bezeichner in `templates/`, `assets/`, `src/`, `tests/`, `config/` ohne Treffer, ausgenommen UI-Texte
- [ ] Codeception-Acceptance auf neue URLs/Selektoren angepasst
- [ ] Vorschläge für Verweise in `CLAUDE.md`, Rules/Skills an Haupt-Agent

## Akzeptanzkriterien
- Kein deutscher Bezeichner in `templates/`, `assets/`, `config/`, `src/`, `tests/`; Ausnahme: UI-Texte für Endnutzer
- Keine Übergangs-Formularnamen aus F16b mehr; HTML-Formularnamen/-IDs englisch
- Web-URLs englisch, Redirects/Links funktionieren
- Translation-Keys englisch, sichtbare Texte unverändert deutsch
- `composer test` (inkl. Codeception), `composer stan`, `composer cs` grün

## Entscheidungen
- Alte deutsche Web-URLs ohne Weiterleitung (Projekt ohne Produktiv-Nutzer; Empfehlung)

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

keine

## Developer-Prompt
```text
Ziel: Templates, Assets, Web-URLs, Translation-Keys englisch; UI-Texte bleiben deutsch.
Vorab: Selektoren in Codeception-Tests (CSS/IDs/Texte) prüfen.
Vorgabe: Sichtbares Verhalten und Texte unverändert.
Ablauf: Skill feature-umsetzen.
```
