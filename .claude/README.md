# `.claude/` – Übersicht

Doku für Menschen; wird nicht automatisch in Agent-Kontexte geladen.

## Projektdateien
- `CLAUDE.md` – Projektanweisungen (in jeden Kontext geladen, daher kurz halten)
- `glossar.md` – Fachbegriffe
- `BACKLOG/` – Backlog-Items / User Stories

## Agents (`agents/`)
| Agent | Modell | Aufgabe |
|---|---|---|
| `po_assistent` | sonnet | Backlog anlegen/prüfen, Status Offen/promptready, Developer-Prompt (einziger Schreiber in `BACKLOG/`, außer Status-Feld durch Haupt-Agent) |
| `symfony_architect` | opus | technischer Entwurf, Abschnitte für `developer`, nur lesend |
| `developer` | sonnet | TDD Red→Green→Refactor je Abschnitt (Tests + Code), PostToolUse-Hook `hooks/phpcbf.sh` |
| `reviewer/code_reviewer` | sonnet | Architektur + Lesbarkeit |
| `reviewer/design_reviewer` | sonnet | REST-API und Web-UI (nur bei API-/UI-Änderung) |
| `reviewer/security_reviewer` | sonnet | Symfony Security, OWASP, Secrets, Abhängigkeiten |
| `reviewer/testquality_reviewer` | sonnet | AK-Abdeckung, Testebene, Assertions, Red-Nachweis |
| `reviewer/main_reviewer` | opus | Gate-Hash-Prüfung, Verifikation, Konsolidierung, Urteil |

## Skills (`skills/`)
- `feature-umsetzen` – Orchestrierung durch den Haupt-Agent (Reihenfolge, Abbruchkriterien, Delegation)
- `best-practice` – Symfony-Best-Practices (in alle Entwicklungs- und Review-Agents vorgeladen)
- `commit` – Commit-Vorgehen (`/commit`)

## Rules (`rules/`, per `paths:` nur bei PHP-/Testdateien geladen)
- `TDD.md` – Test-Driven Development
- `code_style.md` – nur was phpcs nicht prüft (PSR-12 selbst prüft `phpcs.xml.dist`)

## Skripte / Hooks
- `scripts/gates.sh` – Quality-Gates (test = PHPUnit + Codeception-Acceptance, stan, cs, audit, schema; Selenium muss laufen) einmal ausführen → `var/qa/gates.txt` mit Diff-Hash; `--check` prüft Aktualität
- `hooks/phpcbf.sh` – Auto-Fix PSR-12 nach Write/Edit im Agent `developer`
- `settings.json` – (noch nicht angelegt) Vorschlag: Permission-Allowlist für Container-/Git-Lesebefehle, keine `bypassPermissions`

## Doku (`docs/`)
- `bewertung.md` – Schweregrade, Befundformat, Urteil, Definition of Done
- `eval_and_grading.md` – Hinweis Evals (nicht umgesetzt), Idee BACKLOG-Sperre per Hook

## Token-Ökonomie (Grundsätze)
- Modell-Tiering per `model:` im Agent-Frontmatter.
- SSOT: Regel steht in genau einer Datei (Rule > Skill > Agent-Body).
- Gates genau einmal pro Runde, Reviewer lesen nur `var/qa/gates.txt`.
- Max. 3 Gate-Runden pro Feature, dann Stopp und User fragen.
