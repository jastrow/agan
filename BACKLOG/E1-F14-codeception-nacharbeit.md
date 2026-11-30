---
id: E1-F14
titel: Codeception-Nacharbeit (Minor-Befunde aus Review E1-F13)
epic: E1
status: promptready
voraussetzungen:
  - E1-F13
---

# E1-F14: Codeception-Nacharbeit (Minor-Befunde aus Review E1-F13)

## User Story
Als Entwickler will ich die Minor-Befunde aus dem Review von E1-F13 beheben. Nutzen: Acceptance-Setup robuster, besser dokumentiert, sauberer im Code-Style.

## Aufgaben
### 1. Kopplung TEST_TOKEN
- [ ] `docker/nginx/acceptance.conf` (Zeile ~17): Kommentar, dass `_acceptance` mit `tests/Acceptance.suite.yml` (Zeile ~12) gekoppelt ist
- [ ] `tests/Acceptance.suite.yml`: gleicher Kommentar in Gegenrichtung
- [ ] Kommentar nennt Folge bei Abweichung: Browser und Testprozess nutzen verschiedene DBs (leere Seite / HTTP 500)

### 2. Testserver absichern
- [ ] `docker/nginx/acceptance.conf` (Zeile ~16): Kommentar „Testserver nie per `ports` veröffentlichen“ (läuft mit Test-Defaults und `APP_DEBUG` aus `.env`)
- [ ] `fastcgi_param APP_DEBUG 0;` nicht setzen (siehe Entscheidungen)

### 3. AcceptanceDatenbank
- [ ] `tests/Support/Helper/AcceptanceDatenbank.php`: `pruefeDatenbank()` zusätzlich direkt vor dem TRUNCATE in `_before` aufrufen (bleibt in `_beforeSuite`)
- [ ] `phpcs:disable` ohne `phpcs:enable` beheben: Geltungsbereich eingrenzen (nur betroffene Zeilen/Methoden) oder `phpcs:enable` setzen
- [ ] `\Codeception\TestInterface` inline → `use`-Import
- [ ] `\assert` als Typverengung → `instanceof` + `LogicException`
- [ ] Setzen von `$_SERVER` / `$_ENV` / `putenv`: Begründungskommentar ergänzen

### 4. StartseiteCest
- [ ] `tests/Acceptance/StartseiteCest.php`: Faker-Herstellername als Erwartung → fester Name (Escaping-Flake-Risiko)
- [ ] Kommentar: Test 2 hängt vom Reset in `_before` ab

### 5. composer.json
- [ ] Script `test:codecept`: `@test-setup` (JWT-Keys) vor `codecept run` aufrufen

### 6. Deprecation
- [ ] Verursacher von „Doctrine\DBAL\Types\DateTimeType is deprecated“ (indirekt, Vendor, im Codeception-Lauf in `var/qa/gates.txt`) feststellen
- [ ] Ergebnis im Abschlussbericht nennen (Paket, Version, Ursache, Behebung durch Update möglich ja/nein)
- [ ] Keine eigene Unterdrückung / Filter ohne Rücksprache mit dem User

## Akzeptanzkriterien
- Beide Dateien (`acceptance.conf`, `Acceptance.suite.yml`) enthalten Kopplungskommentar zu `_acceptance`
- `acceptance.conf` enthält Warnung zu `ports`
- `pruefeDatenbank()` läuft vor jedem TRUNCATE; Test mit falscher DB bricht mit klarer Meldung ab
- `AcceptanceDatenbank.php`: kein `phpcs:disable` ohne passendes Gegenstück; `composer cs` grün
- Kein `\assert` und kein inline-FQCN in `AcceptanceDatenbank.php`
- `StartseiteCest` nutzt festen Herstellernamen; Test 2 dokumentiert Abhängigkeit
- `composer test:codecept` erzeugt JWT-Keys, falls nicht vorhanden
- Verursacher der Deprecation benannt
- `composer test`, `composer stan`, `composer cs` grün; Codeception Acceptance grün

## Entscheidungen
- `APP_DEBUG 0` im Testserver setzen? → Nein, nur Kommentar (Debug-Details helfen bei Acceptance-Fehlern; Server nicht öffentlich)
- Selenium-Vorabcheck mit eigener Meldung? → Nein, nicht Teil dieser Story (Codeception-Fehlermeldung genügt)
- Acceptance-Test mit JS/Turbo/Stimulus? → Nicht Teil dieser Story, ggf. eigene spätere Story
- Deprecation unterdrücken? → Nein, nur Verursacher feststellen und vermerken; Unterdrückung nur nach Rücksprache mit dem User

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

keine

## Developer-Prompt
```text
Ziel: Minor-Befunde aus Review E1-F13 gemäß Aufgaben/AK/Entscheidungen beheben. Reine Nacharbeit, kein neues Verhalten.

Hinweise:
- Aufgabe 6 (Deprecation): nur analysieren und berichten, nichts unterdrücken.
- `phpcs:disable`: Geltungsbereich minimal halten; `composer cs` muss ohne Disable-Lücken grün sein.
- Keine neue Komponente, kein TechStack-Eintrag nötig.

Ablauf: Skill `feature-umsetzen`.
```
