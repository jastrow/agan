---
id: E1-F16
titel: Programmcode ins Englische übersetzen (mit Namensprüfung)
epic: E1
status: finished
voraussetzungen:
  - E1-F15
  - E2-F5c
---

# E1-F16: Programmcode ins Englische übersetzen (mit Namensprüfung)

## User Story
Als Entwickler will ich, dass der gesamte Programmcode englisch benannt ist und die Namen fachlich sinnvoll gewählt sind. Nutzen: einheitliche Codebasis, bessere Lesbarkeit, keine Misch-Sprache (aktuell Deutsch/Englisch gemischt).

## Aufgaben
Sammel-Story (Umbrella). Umsetzung nur über Teilstories, Reihenfolge a → b → c → d.
- [ ] `E1-F16a-code-englisch-namenskonzept.md`: Namenskonzept, Mapping, Glossar
- [ ] `E1-F16b-code-englisch-php-code.md`: `src/`, `tests/`, `config/`, Entities, Migrationen neu
- [ ] `E1-F16c-code-englisch-api.md`: API-Pfade, JSON-Felder, OpenAPI, Postman
- [ ] `E1-F16d-code-englisch-frontend.md`: Templates, Assets, Web-URLs, Translation-Keys

## Akzeptanzkriterien
- Alle Teilstories `finished`
- Kein deutscher Bezeichner mehr in `src/`, `tests/`, `templates/`, `config/`, `assets/`; Ausnahme: UI-Texte für Endnutzer
- Verhalten unverändert, alle Gates grün

## Entscheidungen
- UI-Texte für Endnutzer (Twig, Mails, Validierungsmeldungen, Problem-Details-`title`/`detail`) → bleiben deutsch; Translation-Keys englisch, Werte deutsch
- Backlog-Dateien (inkl. Dateinamen), `glossar.md`, `CLAUDE.md`, Rules/Skills → bleiben deutsch; nur Programmcode wird englisch
- API-Pfade/JSON-Felder → im Umfang, Änderung direkt unter `/api/v1` (A)
- DB-Schema → keine nachträgliche Migration; Änderung im Stammcode/Entities, DB wird neu aufgesetzt; bestehende Migrationen werden durch eine neu erzeugte Initial-Migration ersetzt (PO-Auslegung der Antwort)
- Web-URLs → englisch (A)
- Kommentare/PHPDoc → englisch
- Commit-Messages → bleiben deutsch, bestehende unverändert
- Kriterium „sinnvolle Namen“ → eigenes Ermessen; Vorschlag in F16a
- Aufteilung → Teilstories (Empfehlung angenommen); DB-Migration in F16b integriert, da Entity-Umbenennung sofort neues Schema braucht
- Namenskollision mit Fremdcode → bei Kollision Präfix/Alternativname (A)
- Domänenbegriffe → Mapping in F16a (Ware → `Article`, Sperre → `Reservation`, Eigenschaft → `ProductAttribute`)

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

keine
