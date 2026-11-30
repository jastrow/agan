---
paths:
  - "src/**/*.php"
  - "tests/**/*.php"
  - "config/**/*.php"
  - "migrations/**/*.php"
---

## PHP-Codestil

PSR-1/PSR-12 prüft und korrigiert phpcs deterministisch (`phpcs.xml.dist`) – nicht nachlesen, sondern `composer cs-fix` / `composer cs` laufen lassen (beim Agent `developer` automatisch per Hook). Hier steht nur, was phpcs nicht prüft.

- Jede PHP-Datei: `declare(strict_types=1);`. Keine Seiteneffekte in Dateien, die Klassen deklarieren.
- Vollständige Typen für Parameter, Rückgaben und Properties. Kein `mixed`, wenn ein genauerer Typ möglich ist. Array-Strukturen per PHPDoc (`list<Foo>`, `array<string, int>`, Array-Shapes).
- Klassen standardmäßig `final`. `readonly` für Services ohne Zustand, DTOs und Value Objects. Constructor Property Promotion.
- Moderne Sprachmittel (PHP 8.5), wo lesbarer: Enums statt Konstanten, `match` statt `switch`, Nullsafe-Operator, First-Class-Callables; Property Hooks und asymmetrische Sichtbarkeit nur, wenn sie das Modell vereinfachen.
- Named Arguments in `src/`: bei jedem Aufruf mit mehr als einem Argument (Methoden, Konstruktoren, statische Aufrufe, Funktionen, Attribute) alle Argumente benennen. Ausnahme nur, wo technisch nicht möglich (variadische Parameter wie die Werte von `sprintf`, Spread `...`, Callables ohne bekannte Signatur). In `tests/` positionell lassen (auch `assertSame` usw.).
- Sprechende Namen gemäß Intention und Inhalt.
- Beträge als `int` in Cent, nie `float`.
- Keine Fehlerunterdrückung (`@`), keine leeren `catch`-Blöcke, konkrete Exception-Klassen statt pauschal `\Throwable`.
- Kein auskommentierter oder toter Code. Kommentare erklären das Warum.
- `composer stan` (PHPStan Level 8) → 0 Fehler. Kein `@phpstan-ignore`, keine Baseline ohne Rückfrage beim User.
