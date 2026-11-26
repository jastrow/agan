# Bewertung und Freigabe (Review)

> Gemeinsame Bewertungsgrundlage für alle Reviewer-Agents und das Quality-Gate des Haupt-Agents.

## Schweregrade
| Grad | Bedeutung | Beispiele | Folge |
|---|---|---|---|
| **Blocker** | Falsches Verhalten, Sicherheitslücke, Datenverlust, AK nicht erfüllt, Gate rot | SQL-Injection, fehlende Zugriffskontrolle, Test rot, Secret im Repo, Migration zerstört Daten | Freigabe verweigert |
| **Major** | Verstoß gegen Projektregeln oder Architektur, der Wartung/Erweiterung deutlich erschwert | Logik im Controller, fehlender Test für ein AK, Komponente außerhalb Tech-Stack, N+1 in Liste, falscher HTTP-Status | Freigabe verweigert |
| **Minor** | Verbesserung sinnvoll, aber kein Risiko | Unklarer Name, kleine Duplizierung, fehlender Grenzfalltest | Freigabe möglich, Befund wird gemeldet |
| **Nit** | Geschmack, Kleinigkeit | Formulierung eines Kommentars | Optional |

## Befundformat (alle Reviewer)
```
[<Grad>] <Kategorie> – <Datei>:<Zeile>
Befund: <was ist falsch, konkret>
Auswirkung: <welches Szenario geht schief>
Vorschlag: <konkrete Änderung>
```
- Nur belegbare Befunde mit Datei und Zeile. Keine Vermutungen ohne Prüfung im Code.
- Bestehende Probleme außerhalb des Diffs als `[vorbestehend]` kennzeichnen, nicht als Blocker der aktuellen Änderung.

## Urteil (main_reviewer)
- `freigegeben`: keine Blocker, keine Major, Quality-Gate grün.
- `nacharbeit`: mindestens ein Blocker oder Major, oder Gate rot.
- Gate = Inhalt von `var/qa/gates.txt` (erzeugt von `.claude/scripts/gates.sh`), nur gültig, wenn `gates.sh --check` `AKTUELL` meldet.
- Jeder Reviewer läuft pro Feature genau einmal. Nach `nacharbeit` prüft der Haupt-Agent die Behebung selbst (Gates + Befund für Befund), kein erneuter Review-Lauf.

## Definition of Done (Checkliste)
- [ ] Alle Akzeptanzkriterien der Backlog-Datei erfüllt und nachgewiesen (Test oder dokumentierte manuelle Prüfung).
- [ ] TDD eingehalten: Red-Fehlschlag dokumentiert, Tests vor Produktionscode, Assertions nach Red nicht aufgeweicht.
- [ ] `composer test` grün (Unit, Integration, Functional), keine Deprecations.
- [ ] `composer stan` Level 8: 0 Fehler, keine neuen Ignores/Baseline.
- [ ] `composer cs` PSR-12: 0 Verstöße.
- [ ] Migrationen laufen, `doctrine:schema:validate` in sync.
- [ ] Nur Komponenten aus dem Tech-Stack (`CLAUDE.md`).
- [ ] Keine Secrets, Keys oder generierten Dateien im Diff.
- [ ] Glossarbegriffe korrekt verwendet (`glossar.md`).
- [ ] Abweichungen vom Developer-Prompt begründet und an den User gemeldet.
