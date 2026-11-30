---
name: commit
description: Commit-Vorgehen für dieses Projekt (Format der Commit-Message mit Bezug auf die Backlog-Datei, Prüfungen vor dem Commit). Laden, wenn der User einen Commit verlangt oder /commit aufruft. Nie ohne Auftrag des Users committen.
---

# Commit

## Wann
- Nur auf ausdrücklichen Auftrag des Users. Kein automatischer Commit nach Umsetzung oder Review.
- Nur der Haupt-Agent committet. Subagents committen nie.
- Push nur auf eigenen Auftrag.

## Vor dem Commit prüfen
1. `git status` und `git diff --stat` lesen. Nur Dateien committen, die zur Aufgabe gehören.
2. Qualität grün: `.claude/scripts/gates.sh --check` meldet `AKTUELL` und `var/qa/gates.txt` ist grün; sonst `.claude/scripts/gates.sh` ausführen. Rot → nicht committen, User informieren.
3. Keine Secrets und keine generierten Dateien:
   - nicht: `.env.local`, `.env.*.local`, `config/jwt/*.pem`, `var/`, `vendor/`, `.phpunit.cache/`, `tests/_output/`, `tests/Support/_generated/`, `.phpcs-cache`, `.DS_Store`
   - `.env` / `.env.test` nur mit Defaults ohne echte Secrets.
4. Bei Unsicherheit über einzelne Dateien: User fragen.

## Message-Format
```
<Backlog-Dateiname ohne .md>: <wenige Worte, worum es geht>

Co-Authored-By: <Attribution laut System-Vorgabe>
```
- Erste Zeile: Bezug auf die Backlog-Datei mit genauem Namen, z. B. `E1-F1-techstack-setup`.
- Beschreibung: Deutsch, kurz, Ergebnis statt Tätigkeit. Beispiel: `E1-F1-techstack-setup: Entwicklungsumgebung Backend aufgesetzt`.
- Kein Backlog-Bezug (z. B. Agent-/Regeländerungen): Bereich voranstellen, z. B. `claude: Agents und Skills ergänzt`.
- Kein Body nötig. Bei Abweichungen vom Backlog (z. B. bewusst ausgelassene Punkte) kurze Stichpunkte im Body.
- Attribution-Zeile gemäß aktueller System-Vorgabe ans Ende.

## Umfang
- Ein Commit pro Backlog-Feature oder abgeschlossenem Arbeitsschritt.
- Keine fremden, unbeteiligten Änderungen mitcommitten. Gibt es welche → User fragen.

## Nach dem Commit
- `git log --oneline -1` melden.
- Ist das Feature fertig, Review bestanden und vom User freigegeben: Haupt-Agent setzt Feld `status` der Backlog-Datei auf `finished`.
