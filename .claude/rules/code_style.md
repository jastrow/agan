## PHP-Codestil

Lies vor dem Erstellen oder Ändern von PHP-Code die Dateien
`.claude/rules/PSR-12-extended-coding-style-guide.txt` und
`.claude/rules/PSR-1-basic-coding-standard.txt`.
(Bewusst `.txt`: werden nicht automatisch in jeden Kontext geladen, nur bei Bedarf gelesen.)

Wende beide Standards auf neuen und geänderten PHP-Code an.

Wenn sinnvoll sollen die neusten PHP Standards und Fähigkeiten eingesetzt werden, wie auch alles typensicher sein soll. Variablennamen sollen sprechend sein, der Intention und dem Inhalt entsprechen.

### Konkret (PHP 8.5, Symfony 8.1)
- Jede PHP-Datei: `declare(strict_types=1);`.
- Vollständige Typen für Parameter, Rückgaben und Properties. Kein `mixed`, wenn ein genauerer Typ möglich ist. Array-Strukturen per PHPDoc (`list<Foo>`, `array<string, int>`, Array-Shapes) beschreiben.
- Klassen standardmäßig `final`. `readonly` für Services ohne Zustand, DTOs und Value Objects. Constructor Property Promotion.
- Moderne Sprachmittel nutzen, wo sie lesbarer sind: Enums statt String-/Int-Konstanten, `match` statt `switch`, Named Arguments bei vielen oder booleschen Parametern, Nullsafe-Operator, First-Class-Callables, Property Hooks und asymmetrische Sichtbarkeit (PHP 8.4+) nur wenn sie das Modell vereinfachen.
- Beträge als `int` in Cent, nie `float`.
- Keine Fehlerunterdrückung (`@`), keine leeren `catch`-Blöcke. Gefangene Exceptions gezielt (konkrete Klasse), nie pauschal `\Throwable` ohne Grund.
- Keine auskommentierten Code-Reste, kein toter Code. Kommentare erklären das Warum, nicht das Was.

### Prüfung (im Container)
- `composer cs` → 0 Verstöße (PSR-12, `phpcs.xml.dist`). Auto-Fix: `composer cs-fix`.
- `composer stan` → PHPStan Level 8, 0 Fehler. Kein `@phpstan-ignore` und keine Baseline ohne Rückfrage beim User.
