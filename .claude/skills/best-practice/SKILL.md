---
name: best-practice
description: Symfony-Best-Practices für dieses Projekt (Symfony 8.1, PHP 8.5, Docker/Nginx, PostgreSQL, REST mit eigenen Controllern + DTOs). Laden vor Planung, Implementierung, Tests oder Review von PHP-/Symfony-Code, Konfiguration, Migrationen oder Templates.
---

# Best Practices (Symfony)

Grundlage: https://symfony.com/doc/current/best_practices.html, angepasst an den Tech-Stack in `CLAUDE.md`.
Neue Komponenten nur nach Rückfrage (siehe `CLAUDE.md`).

## Befehle
- Alles im Container: `docker compose exec php <befehl>`.
- Console: `docker compose exec php php bin/console ...`.
- Qualität: `composer test`, `composer stan`, `composer cs`, `composer cs-fix` (im Container).
- App: http://localhost:8080 (Nginx). Kein `symfony serve`.

## Pakete und Konfiguration
- Pakete mit `composer require <paket>` installieren, Flex-Rezept Bundle und Basis-Konfig erzeugen lassen.
- `config/bundles.php` und Bundle-Konfig nur von Hand, wenn kein Rezept läuft (Contrib-Rezepte werden ignoriert, z. B. gesdinet, nelmio/api-doc, dama).
- Docker-Rezepte sind abgeschaltet (`extra.symfony.docker: false`). `compose.yaml` nur von Hand pflegen.
- Vor eigener Infrastruktur (Cache, Locks, Queues, HTTP-Client, Mailer, Scheduler) prüfen, ob eine Symfony-Komponente das abdeckt. Ist sie nicht im Tech-Stack → Rückfrage.

## Konventionen
- PHP-Attribute für Framework-Metadaten: `#[Route]`, `#[MapRequestPayload]`, `#[MapQueryString]`, `#[IsGranted]`, `#[Assert\...]`, `#[AsCommand]`, `#[AsEventListener]`, `#[AsAlias]`, `#[AsTaggedItem]`, `#[Autoconfigure]`.
- Routing per `#[Route]`. YAML-Routing nur für Vendor-Routen (z. B. `config/routes/nelmio_api_doc.yaml`).
- Autowiring und Autoconfiguration nutzen. Konstruktor-Typ-Hints. Sonst `#[Autowire]` (Parameter, Env) oder `#[Target]` (mehrere Implementierungen). YAML-Service-Definition nur als letzter Ausweg.
- Controller schlank, Logik in Services. Bevorzugt `final readonly` Klassen mit `__invoke` und Konstruktor-Injection. `AbstractController` nur, wenn dessen Helfer gebraucht werden.
- API-Pfade unter `/api/v1/...`. Eigene Controller + DTOs, keine API Platform.
- Request-Daten per `#[MapRequestPayload]` / `#[MapQueryString]` an DTOs binden (Serializer + Validator). Kein manuelles `json_decode()`.
- Validierung per Validator (`#[Assert\...]`), Fehler → HTTP 422.
- Zugriffsschutz per Security (Firewall, `access_control`, Voter). Web: Session + Form-Login. API: JWT, stateless.
- Constructor Property Promotion. `readonly` für DTOs und Value Objects.
- Interfaces für austauschbare Abhängigkeiten (z. B. `App\Health\DatabaseHealthCheckInterface`), damit Tests sie ersetzen können.
- Zeit über `symfony/clock` (`ClockInterface`), nie `new \DateTimeImmutable()` direkt in Logik.
- IDs als UUID (`symfony/uid`).
- Gegenseitiger Ausschluss nie über eigene Flags oder Lock-Dateien. `symfony/lock` nicht im Tech-Stack → bei Bedarf Rückfrage.

## Datenbank
- Schemaänderungen nur über Migrations: `make:migration` bzw. `doctrine:migrations:diff`, dann `doctrine:migrations:migrate`.
- Nie `doctrine:schema:update`, kein handgeschriebenes SQL am Schema vorbei.
- Nach Migration: `doctrine:schema:validate` muss „in sync“ melden.

## Secrets
- `.env` wird committed, nur Defaults ohne echte Secrets.
- Echte Secrets in `.env.local` (gitignored) oder Secrets-Vault (`bin/console secrets:set`). Lesen per `%env(...)%`.
- JWT-Keys (`config/jwt/*.pem`) nie committen.

## Maker-Bundle
- `bin/console make:*` mit allen Argumenten und `--no-interaction`. Makers fragen sonst interaktiv und hängen.
- Braucht ein Maker trotzdem Eingaben → Code von Hand schreiben.

## Tests
- TDD gemäß `.claude/rules/TDD.md`.
- Suites: `tests/Unit` (`TestCase`), `tests/Integration` (`KernelTestCase`, echte DB), `tests/Functional` (`WebTestCase`, HTTP).
- Feature erst fertig, wenn ein Test es so nutzt wie ein Aufrufer: HTTP-Request für Controller, Service-Aufruf für Services. „Wirft keinen Fehler“ reicht nicht.
- Test-DB `app_test` wird von `composer test` angelegt und migriert. Isolation per `dama/doctrine-test-bundle`, Testdaten per `zenstruck/foundry`.
- Services im Test ersetzen: `self::getContainer()->set(<Interface>::class, $stub)`.

## Code-Style
- PSR-12 per PHP CodeSniffer (`phpcs.xml.dist`): `composer cs`, Korrektur `composer cs-fix`.
- PHPStan Level 8: `composer stan`.
- Details: `.claude/rules/code_style.md`.

## Nachschlagen statt raten
Framework-APIs ändern sich, Trainingswissen kann veraltet sein. Im Projekt nachsehen:
- `bin/console about`: Versionen, Umgebung, Pfade.
- `bin/console debug:router`, `debug:container`, `debug:autowiring <name>`, `debug:config <bundle>`, `config:dump-reference <bundle>`.
- `bin/console lint:container`, `lint:yaml config/` vor dem Ausführen.
- Quellcode und Docblocks unter `vendor/`, `UPGRADE-*.md` der Pakete.
- Fehler: zuerst `var/log/dev.log` lesen, dann Code ändern.
- Doku: https://symfony.com/doc/current/ (Version passend zu `composer.json`, aktuell 8.1).
