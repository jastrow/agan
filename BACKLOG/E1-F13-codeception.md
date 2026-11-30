---
id: E1-F13
titel: Acceptance-Tests mit Codeception (TechStack-Erweiterung)
epic: E1
status: mergerequest
voraussetzungen:
  - E1-F1
---

# E1-F13: Acceptance-Tests mit Codeception (TechStack-Erweiterung)

## User Story
Als Entwickler will ich Acceptance-Tests im echten Browser (WebDriver) mit Codeception schreiben und ausführen. Nutzen: Web-Oberfläche end-to-end testbar; PHPUnit bleibt für alle übrigen Tests.

## Aufgaben
### 1. TechStack erweitern
- [x] `CLAUDE.md`, Abschnitt „TechStack“: Codeception + Module, Dev-Dienst Selenium (Chrome), Befehl `vendor/bin/codecept run` (vom Haupt-Agent bereits eingetragen)
- [x] `BACKLOG/roadmap.md`: Definition of Done um „Codeception Acceptance grün“ ergänzt (erledigt)
- [ ] `.claude/rules/TDD.md`: Testarten, Ordner, Befehle um Acceptance-Tests (Codeception) ergänzen; PHPUnit-Regeln bleiben
- [ ] `.claude/skills/` und `.claude/README.md`: Verweise auf Tests prüfen, ergänzen
- [ ] `.claude/scripts/gates.sh`: Codeception einbinden (siehe Abschnitt 3)
- [ ] `.gitignore`: `tests/_output/` ergänzen

### 2. Installation und Konfiguration
- [ ] Composer (dev) im Container: `codeception/codeception`, `codeception/module-webdriver`, `codeception/module-asserts`
- [ ] Compose-Dienst Selenium mit Chrome (nur Dev) ergänzen
- [ ] `codeception.yml` und Suite `Acceptance` (WebDriver, Host Selenium, URL der App im Compose-Netz) anlegen
- [ ] Testdatenbank: Datenaufbau per Foundry, Reset zwischen Tests ohne DAMA (Browser-Request läuft in eigenem Prozess, DAMA-Transaktion greift nicht)
- [ ] DAMA für PHPUnit-Tests unverändert lassen

### 3. Integration Qualität
- [ ] Composer-Scripts `test:phpunit` und `test:codecept`; `composer test` ruft beide auf
- [ ] `.claude/scripts/gates.sh` ruft Tests über `composer test` auf, Ausgabe in `var/qa/gates.txt`
- [ ] PHPStan und PHPCS decken Codeception-Tests (`tests/Acceptance`) ab

### 4. Referenz
- [ ] Ein Beispieltest in Suite `Acceptance` (z. B. Startseite/Login-Seite lädt, sichtbarer Text)
- [ ] Bestehende PHPUnit-Tests unverändert

## Akzeptanzkriterien
- Nur Suite `Acceptance` (WebDriver); keine Unit-/Functional-/Api-Suite in Codeception
- `docker compose exec -T php vendor/bin/codecept run` ist grün
- `composer test` ist grün und führt PHPUnit und Codeception aus
- `.claude/scripts/gates.sh` ist grün
- PHPStan Level 8 und PHPCS (PSR-12) ohne Fehler
- `CLAUDE.md` und `.claude/rules/TDD.md` nennen Codeception (nur Acceptance) und Selenium
- Mindestens ein lauffähiger Acceptance-Test
- Bestehende PHPUnit-Tests laufen unverändert und grün
- Deprecations, Notices und Warnings lassen PHPUnit-Tests weiter fehlschlagen

## Entscheidungen
- Verhältnis zu PHPUnit → Codeception nur für Acceptance-Tests; PHPUnit bleibt für alles andere
- Suites → nur `Acceptance`
- Migration bestehender Tests → keine; nur neue Acceptance-Tests in Codeception
- Acceptance-Treiber → WebDriver (neuer Compose-Dienst Selenium/Chrome)
- Module → `codeception/codeception`, `module-webdriver`, `module-asserts` (kein Symfony-/Doctrine-/REST-Modul, da keine Functional-/Api-Suite)
- Foundry/DAMA → Foundry weiter für Testdaten; DAMA nur PHPUnit (Empfehlung übernommen, angepasst an Acceptance)
- `composer test` → Scripts `test:phpunit` und `test:codecept`, `composer test` ruft beide auf (Empfehlung übernommen)
- Dokumentation → Regeln/Befehle als Aufgabe in dieser Datei anpassen → ja
- TechStack-Erweiterung (`codeception/codeception`, `codeception/module-webdriver`, `codeception/module-asserts`, Compose-Dienst Selenium/Chrome nur Dev) → vom User ausdrücklich freigegeben

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

## Developer-Prompt
```text
Ziel: Codeception nur als Acceptance-Suite (WebDriver, Selenium/Chrome) einführen; PHPUnit bleibt. Umfang siehe Aufgaben/AK/Entscheidungen.
Vorab:
- Aufgabe 1: CLAUDE.md und roadmap.md sind bereits erledigt. Übrig: Rules/TDD.md, Skills, .claude/README.md, gates.sh, .gitignore.
- Browser läuft im Selenium-Container: App-URL im Compose-Netz (Nginx-Dienstname) nutzen, nicht localhost.
- DB-Reset: DAMA wirkt nicht über Prozessgrenzen; Foundry-basierten Reset in Acceptance-Setup lösen, eigene Test-DB, Dev-DB nie berühren.
- Codeception-Version muss zu PHP 8.5 und PHPUnit-Version passen; Konflikte vorab per composer prüfen.
- Selenium-Image/Tag mit User-Vorgabe abstimmen, falls mehrere Optionen (ARM/Apple Silicon beachten).
Ablauf: Skill feature-umsetzen.
```
