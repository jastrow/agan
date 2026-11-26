---
name: feature-umsetzen
description: Ablauf für die Umsetzung eines Backlog-Features (Status promptready) durch den Haupt-Agent – Entwurf, TDD per developer, Quality-Gate, Review, Abschluss. Laden, sobald ein Backlog-Item umgesetzt, implementiert oder reviewt werden soll ("setze E1-F2 um", "Feature umsetzen", "Review starten").
---

# Feature umsetzen (Haupt-Agent)

Orchestrierung = Aufgabe des Haupt-Agents, kein eigener Agent. Voraussetzung: Backlog-Datei hat Status `promptready`.

## Reihenfolge (verbindlich)

| # | Schritt | Wer | Ergebnis / Gate |
|---|---|---|---|
| 1 | Entwurf | `symfony_architect` | Plan mit Dateien, Testfällen, Abschnitten. Entfällt nur bei rein mechanischen Aufgaben; dann begründen. |
| 2 | TDD je Abschnitt | `developer` | Red → Green → Refactor im selben Kontext. Ein Auftrag = ein Feature-Abschnitt (z. B. „Registrierung“), nicht ein Testfall. Abschnitte nacheinander. |
| 3 | Test-Schutz | Haupt-Agent | Nach jedem Abschnitt `git diff tests/` lesen: keine nachträglich aufgeweichten Assertions, Red-Nachweis im Bericht plausibel. |
| 4 | Quality-Gate | Haupt-Agent | `.claude/scripts/gates.sh` (genau einmal, schreibt `var/qa/gates.txt`), dazu manuelle AK-Prüfung (z. B. `curl` gegen Nginx). Rot → zurück zu 2. |
| 5 | Status | Haupt-Agent | Feld `status` → `mergerequest` (direkte Edit der Frontmatter-Zeile, sonst nichts an der Datei). |
| 6 | Fachreview | `code_reviewer`, `security_reviewer`, `testquality_reviewer`, ggf. `design_reviewer` | Parallel, nur lesend. `design_reviewer` nur bei API-/UI-Änderung. |
| 7 | Konsolidierung | `main_reviewer` | Diff + Fachbefunde, verifiziert, entdoppelt, bewertet nach `.claude/docs/bewertung.md`. Urteil `freigegeben` / `nacharbeit`. |
| 8 | Nacharbeit | `developer` | Nur bei `nacharbeit`: Blocker/Major beheben (Test zuerst, wenn Verhalten betroffen). Danach 3 + 4. Haupt-Agent prüft jeden Befund selbst am Code. **Kein zweiter Review-Lauf.** |
| 9 | Abschluss | Haupt-Agent | An den User: Änderungen, Prüfungen, Review-Urteil, offene Minor-Befunde. |
| 10 | Commit | Haupt-Agent | Nur auf Auftrag des Users, Skill `commit`. |
| 11 | Status | Haupt-Agent | Nach Commit und Freigabe durch den User: `status` → `finished`. |

## Abbruchkriterien
- Quality-Gate (Schritt 4) max. **3 Runden** pro Feature, inkl. Nacharbeit. Danach Stopp, Bericht an den User (Fehler, Versuche, Vermutung).
- `developer` meldet denselben Blocker zweimal → nicht erneut starten, User fragen.
- Nacharbeit wirft grundlegende neue Fragen auf (Architektur, Security über die Befunde hinaus) → User fragen, ob neue Review-Runde gewünscht.

## Regeln für Delegation
- Auftrag enthält nur: Backlog-Pfad, **AK-Ausschnitt und Aufgaben des aktuellen Abschnitts**, relevanten Teil des Entwurfs, betroffene Dateien, „Keine Änderungen an `BACKLOG/`“. Nicht den ganzen Developer-Prompt oder Entwurf mitschicken; der Agent liest die Datei bei Bedarf selbst.
- Schreibende Agents (`developer`) nie parallel. Parallel nur lesende (Reviewer).
- Reviewer bekommen: Backlog-Pfad, Diff-Umfang (`git status`), Entwurf (kurz), Hinweis auf `var/qa/gates.txt`.
- An `main_reviewer` die Fachberichte unverändert weitergeben, danach nicht weiter im eigenen Kontext zusammenfassen.
- Ergebnisse nicht ungeprüft übernehmen: Testläufe und Diffs stichprobenartig selbst prüfen.
- **Jeder Reviewer läuft pro Feature genau einmal**, auch nicht für Rückfragen erneut.
- `po_assistent` nur einzeln. Neue Komponenten, Abweichungen vom Backlog, geänderte AK: User fragen, Backlog-Änderung über `po_assistent`.
