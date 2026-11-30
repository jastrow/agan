---
paths:
  - "src/**"
  - "tests/**"
  - "config/**"
  - "migrations/**"
---

## TDD für Symfony

Arbeite bei neuen Funktionen, Fehlerkorrekturen und
Verhaltensänderungen in der Reihenfolge Red, Green, Refactor.

Wähle die kleinste Testebene, die das gewünschte Verhalten abdeckt.

- `PHPUnit\Framework\TestCase` für isolierte Fachlogik ohne Symfony-Kernel. → `tests/Unit/`
- `KernelTestCase` für das Zusammenspiel mit dem Symfony-Container,
  der Service-Konfiguration oder einem Doctrine-Repository. → `tests/Integration/`
- `WebTestCase` für HTTP-Verhalten wie Routing, Zugriffskontrolle,
  Formulare und API-Antworten. → `tests/Functional/`
- Codeception Acceptance (WebDriver gegen Selenium/Chromium) für Verhalten, das nur im echten
  Browser prüfbar ist (Stimulus/Turbo/JS, seitenübergreifende Abläufe). → `tests/Acceptance/*Cest.php`
  Codeception nur für diese Suite; alle anderen Ebenen bleiben PHPUnit.

1. **Red.** Schreibe zuerst einen Test für das gewünschte Verhalten.
   Führe ihn mit dem Testbefehl des Projekts aus. Prüfe, ob er wegen
   des fehlenden oder fehlerhaften Verhaltens scheitert. Behebe
   Fehler in der Testumgebung, bevor du den Fehlschlag wertest.
   Bei neuen Klassen gilt „Class not found“ als gültiger Red-Grund;
   bei geänderten Klassen muss eine fachliche Assertion scheitern.
2. **Green.** Ändere den Produktionscode so weit, wie das gewünschte
   Verhalten es erfordert. Führe denselben Test erneut aus und
   behalte seine fachlichen Erwartungen bei.
3. **Refactor.** Vereinfache bei Bedarf Code und Tests. Führe danach
   die betroffene Testsuite aus.

Verwende für Datenbanktests die konfigurierte Testdatenbank und
die im Projekt etablierten Fixtures oder Factories. Nenne im
Abschlussbericht den Testbefehl und das beobachtete Ergebnis.

### Projektspezifisch
- Testbefehle (im Container):
  - alle: `docker compose exec -T php composer test` (PHPUnit + Codeception; einzeln `composer test:phpunit` / `composer test:codecept`)
  - gezielt PHPUnit: `docker compose exec -T php vendor/bin/phpunit --filter <TestName>` bzw. `--testsuite Unit|Integration|Functional`
  - gezielt Acceptance: `docker compose exec -T php vendor/bin/codecept run Acceptance <Name>Cest[:<methode>]`
  - Acceptance braucht den Dev-Dienst `selenium` (`docker compose up -d`); Browser ruft `http://nginx:8088` (APP_ENV=test, DB `app_test_acceptance`). Screenshots/HTML bei Fehlschlag: `tests/_output/`.
- Test-Isolation PHPUnit: `dama/doctrine-test-bundle` (Transaktion je Test). Acceptance: kein DAMA, Modul `AcceptanceDatenbank` leert `app_test_acceptance` vor jedem Test (TRUNCATE). Testdaten überall: `zenstruck/foundry`-Factories, keine manuellen Inserts.
- Zeit: `symfony/clock` (`ClockInterface`, im Test `MockClock`). Kein `new \DateTimeImmutable()` in Logik.
- Austauschbare Abhängigkeiten über Interfaces, im Test per `self::getContainer()->set(<Interface>::class, $stub)` ersetzen.
- Stubs für Rückgabewerte (`createStub`), Mocks (`createMock` + `expects`) nur, wenn die Interaktion selbst das Verhalten ist.
- Testnamen beschreiben Verhalten: `testHealthReturnsServiceUnavailableWhenDatabaseIsUnreachable`.
- Jedes Akzeptanzkriterium der Backlog-Datei ist durch mindestens einen Test abgedeckt, oder es ist begründet, warum nicht (z. B. nur manuell prüfbar).
- PHPUnit läuft mit `failOnDeprecation`, `failOnNotice`, `failOnWarning`: Deprecations sind Fehler (gilt nur für PHPUnit).
