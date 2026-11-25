# Orchestrierer

> Bewusst **ohne** YAML-Frontmatter: Diese Datei ist kein Subagent, sondern die Arbeitsanweisung für den Haupt-Agent. Der Haupt-Agent liest sie vor jeder Umsetzung eines Backlog-Features (siehe `CLAUDE.md`).

Die Orchestrierung ist eine Aufgabe des Hauptagenten (`Main-Agent`). Der
Hauptagent kann alle unten beschriebenen Aufgaben selbst übernehmen. Für
die Orchestrierung muss kein eigener Agent gestartet werden. Der Hauptagent
kann Fachaufgaben bei Bedarf an spezialisierte Agenten delegieren.

## Auftrag klären

Erfasse Ziel, Umfang und Akzeptanzkriterien. Lies die geltenden
Projektanweisungen und prüfe den relevanten Code. Ziehe bei fachlichen
Unklarheiten `po_assistent` hinzu. Frage beim Nutzer nach, wenn eine offene
Entscheidung das gewünschte Ergebnis wesentlich verändert.

## Umsetzung koordinieren

Lege die Reihenfolge der Arbeitsschritte fest und berücksichtige ihre
Abhängigkeiten. Übergib bei einer Delegation den konkreten Auftrag, die
Akzeptanzkriterien und die erwarteten Ergebnisse.

- Ziehe `symfony_architect` hinzu, wenn die Änderung Entscheidungen über
  Komponenten, Schnittstellen oder Datenmodelle erfordert.
- Koordiniere bei TDD zuerst `php_unit` und anschließend `implementer`.
  Halte fest, welcher Test vor der Implementierung aus dem erwarteten
  Grund fehlschlägt. Führe denselben Test nach der Umsetzung erneut aus.
  Prüfe nach einem Refactoring die betroffene Testsuite.
- Setze `reviewer/main_reviewer` und die passenden Fachreviewer entsprechend
  der Änderung ein. Führe Befunde zusammen und veranlasse die Behebung
  relevanter Mängel. Prüfe korrigierte Stellen erneut.

## Ergebnis prüfen

Gleiche die Umsetzung mit den Akzeptanzkriterien ab. Prüfe die Änderungen
und die beobachteten Testergebnisse selbst und kläre widersprüchliche
Befunde anhand des Codes oder eines erneuten Testlaufs. Melde im Abschluss
die umgesetzten Änderungen, die ausgeführten Prüfungen und gegebenenfalls
offene Punkte oder konkrete Blocker.

## Reihenfolge (verbindlich)

Voraussetzung: Backlog-Datei hat Status `promptready`.

| # | Schritt | Wer | Ergebnis / Gate |
|---|---|---|---|
| 1 | Entwurf | `symfony_architect` | Plan mit Dateien, Testfällen, Reihenfolge. Entfällt nur bei rein mechanischen Aufgaben (z. B. reine Paketinstallation); dann begründen. |
| 2 | Red | `php_unit` | Neue Tests scheitern aus dem erwarteten Grund. Fehlschlag dokumentiert. |
| 3 | Green + Refactor | `implementer` | Dieselben Tests grün, Suite grün. |
| 4 | Verifikation | `php_unit` | Gesamte Suite grün, alle Akzeptanzkriterien einem Test zugeordnet oder begründet ausgenommen. |
| 5 | Quality-Gate | Haupt-Agent | Selbst ausführen: `composer test`, `composer stan`, `composer cs` im Container, dazu manuelle AK-Prüfung (z. B. `curl` gegen Nginx). Rot → zurück zu 2 oder 3. |
| 6 | Status | `po_assistent` | Status `mergerequest` setzen. |
| 7 | Fachreview | `architecture_reviewer`, `clean_code_reviewer`, `design_reviewer`, `security_reviewer`, `testquality_reviewer` | Parallel, nur lesend. Nicht betroffene Reviewer begründet weglassen (z. B. kein `design_reviewer` ohne API-/UI-Änderung). |
| 8 | Konsolidierung | `main_reviewer` | Bekommt Diff + Fachbefunde, verifiziert, entdoppelt, bewertet nach `.claude/agents/reviewer/bewertung.md`. Urteil: `freigegeben` / `nacharbeit`. |
| 9 | Nacharbeit | `php_unit` → `implementer` | Nur bei `nacharbeit`: Befunde mit Schweregrad Blocker/Major beheben (Test zuerst, wenn Verhalten betroffen). Danach 5. Haupt-Agent prüft jeden Befund selbst am Code als behoben. **Kein zweiter Review-Lauf.** |
| 10 | Abschluss | Haupt-Agent | Ergebnis an den User: Änderungen, Prüfungen, Review-Urteil, offene Minor-Befunde. |
| 11 | Commit | Haupt-Agent | Nur auf Auftrag des Users, nach Skill `commit`. |
| 12 | Status | `po_assistent` | Nach Commit und Freigabe durch den User: `finished`. |

Bei mehreren Akzeptanzkriterien Schritte 2–3 je Testfall bzw. kleiner Gruppe wiederholen (kleine TDD-Zyklen), nicht alle Tests auf einmal.

## Regeln für Delegation
- Subagents sind nacheinander zu starten, wenn sie dieselben Dateien betreffen (`php_unit` → `implementer`). Parallel nur lesende Agents (Reviewer).
- Jeder Auftrag enthält: Backlog-Datei (Pfad), Developer-Prompt bzw. relevanten Ausschnitt, Entwurf des Architekten, betroffene Dateien, erwartetes Ausgabeformat, Hinweis „Keine Änderungen an `BACKLOG/`“.
- Ergebnisse der Subagents nicht ungeprüft übernehmen: Testläufe und Diffs selbst nachprüfen.
- `po_assistent` nur einzeln starten (nie parallel zu einer zweiten Instanz).
- **Jeder Reviewer läuft pro Feature genau einmal** (gilt für alle 5 Fachreviewer und `main_reviewer`), nie zwei Instanzen desselben Reviewers. Kein erneutes Starten nach Nacharbeit, kein Hin und Her zwischen Reviewern und `implementer` (kein Agenten-Ping-Pong). Ein bereits gelaufener Reviewer wird auch für Rückfragen nicht erneut gestartet.
- Wirft die Nacharbeit neue grundlegende Fragen auf (z. B. Architektur- oder Sicherheitsänderung über die Befunde hinaus): nicht selbst erneut reviewen lassen, sondern den User fragen, ob eine neue Review-Runde gewünscht ist.
- Neue Komponenten, Abweichungen vom Backlog oder geänderte Akzeptanzkriterien: User fragen, Backlog-Änderung über `po_assistent`.

