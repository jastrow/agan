# Evaluation und Grading der KI-Agents

> **Nur Hinweis. In diesem Projekt nicht umgesetzt.**

## Worum es geht
Agents, Skills und Rules unter `.claude/` sind Prompts. Sie sollten wie Code getestet werden (Evals):
- Wiederholbare Testfälle: Eingabe (z. B. Backlog-Datei, Auftrag) → erwartetes Verhalten des Agents.
- Bewertung (Grading) der Ergebnisse: automatisch (Regeln, Skripte), per LLM-as-Judge oder manuell.
- Ziel: Regressionen erkennen, wenn Agent-Beschreibungen, Modelle oder Regeln geändert werden.

## Beispiele für mögliche Evals
- `po_assistent`: setzt bei offenen Fragen nie `promptready`; schreibt nur in `BACKLOG/`; erzeugt Developer-Prompt im vorgegebenen Format.
- `developer`: Tests scheitern vor der Implementierung aus dem erwarteten Grund; Assertions nach Red unverändert; Quality-Gates danach grün.
- Reviewer: finden eingebaute Fehler (z. B. fehlender Voter, N+1, fehlender Test für ein Akzeptanzkriterium); melden keine erfundenen Befunde.
- Orchestrierung: hält die Reihenfolge aus Skill `feature-umsetzen` ein.

## Status
- Nicht umgesetzt, keine Evals vorhanden, keine Werkzeuge dafür im Tech-Stack.
- Bewertung von **Code-Reviews** (Schweregrade, Befundformat, Definition of Done) steht in `.claude/docs/bewertung.md`, nicht hier.

## Idee: technische Sperre für `BACKLOG/` per Hook
Status: nicht umgesetzt. Schreibrecht nur per Anweisung (`CLAUDE.md`) abgesichert.
- `PreToolUse`-Hook im Frontmatter der schreibenden Agents (`developer`), Matcher `Write|Edit|Bash`: Zielpfad in `BACKLOG/` → Exit-Code 2. Läuft nur in diesem Agent, Aufrufer-Erkennung entfällt.
- Analog für lesende Agents (Reviewer, Architect) alle schreibenden Bash-Befehle sperren.
- Ausnahme Haupt-Agent: nur Feld `status` (`mergerequest`/`finished`).
