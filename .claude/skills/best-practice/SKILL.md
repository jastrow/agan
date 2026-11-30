---
name: best-practice
description: Symfony-Best-Practices für dieses Projekt (Symfony 8.1, PHP 8.5, Docker/Nginx, PostgreSQL, REST mit eigenen Controllern + DTOs). Laden vor Planung, Implementierung, Tests oder Review von PHP-/Symfony-Code, Konfiguration, Migrationen oder Templates.
---

# Best Practices (Symfony)

Grundlage: https://symfony.com/doc/current/best_practices.html, angepasst an den Tech-Stack in `CLAUDE.md`.
Neue Komponenten nur nach Rückfrage (siehe `CLAUDE.md`).

## Befehle
- Container-Präfix und Qualitätsbefehle: siehe `CLAUDE.md` (Abschnitt Befehle).
- App: http://localhost:8080 (Nginx). Kein `symfony serve`.

## Pakete und Konfiguration
- Pakete mit `composer require <paket>` installieren, Flex-Rezept Bundle und Basis-Konfig erzeugen lassen.
- `config/bundles.php` und Bundle-Konfig nur von Hand, wenn kein Rezept läuft (Contrib-Rezepte werden ignoriert, z. B. gesdinet, nelmio/api-doc, dama).
- Docker-Rezepte sind abgeschaltet (`extra.symfony.docker: false`). `compose.yaml` nur von Hand pflegen.
- Vor eigener Infrastruktur (Cache, Locks, Queues, HTTP-Client, Mailer, Scheduler) prüfen, ob eine Symfony-Komponente das abdeckt. Ist sie nicht im Tech-Stack → Rückfrage.

## Konventionen
- PHP-Attribute für Framework-Metadaten: `#[Route]`, `#[MapRequestPayload]`, `#[MapQueryString]`, `#[Serialize]`, `#[IsGranted]`, `#[Assert\...]`, `#[AsCommand]`, `#[AsEventListener]`, `#[AsAlias]`, `#[AsTaggedItem]`, `#[Autoconfigure]`.
- Routing per `#[Route]`. YAML-Routing nur für Vendor-Routen (z. B. `config/routes/nelmio_api_doc.yaml`).
- Autowiring und Autoconfiguration nutzen. Konstruktor-Typ-Hints. Sonst `#[Autowire]` (Parameter, Env) oder `#[Target]` (mehrere Implementierungen). YAML-Service-Definition nur als letzter Ausweg.
- Controller schlank, Logik in Services. Bevorzugt `final readonly` Klassen mit `__invoke` und Konstruktor-Injection. `AbstractController` nur, wenn dessen Helfer gebraucht werden.
- Ausnahme CRUD-Ressourcen: Actions einer Ressource mit gemeinsamen Abhängigkeiten (Liste, Detail, Anlegen, Ändern, Löschen) dürfen in einem Controller je Ressource zusammengefasst werden (`final readonly`, je Action eine Methode mit eigenem `#[Route]`, Pfad-/Namenspräfix auf Klassenebene). Actions bleiben dünn (laden → Service → DTO per `#[Serialize]` bzw. `ApiResponder`). Kein generischer Basis-Controller.
- API-Pfade unter `/api/v1/...`. Eigene Controller + DTOs, keine API Platform.
- Request-Daten per `#[MapRequestPayload]` / `#[MapQueryString]` an DTOs binden (Serializer + Validator). Kein manuelles `json_decode()`.
- Antworten mit Body bei festem Status und festen Headern: `#[Serialize]` (`Symfony\Component\HttpKernel\Attribute\Serialize`, ab Symfony 8.1) auf die Action. Die Action gibt das Response-DTO zurück (Rückgabetyp = DTO, nicht `Response`).
  - Status per `code:` (Default 200), Serializer-Gruppen per `context: [AbstractNormalizer::GROUPS => [SerializerGruppen::KATALOG]]`.
  - Gleicher Kontext für alle DTO-Actions eines Controllers → `#[Serialize]` einmal an der Klasse, sonst an der Methode.
    - Ein Attribut an der Methode hat Vorrang vor dem an der Klasse.
    - Actions, die selbst eine `Response` liefern (`created()`, `noContent()`), sind davon nicht betroffen.
  - Seitenlisten geben ein `SeitenResponse` zurück.
  - Im Controller kein `SerializerInterface::serialize()` + `JsonResponse::fromJsonString()` von Hand.
  - Format kommt aus `_format` der Route (Default `json`). API-Routen haben kein `{_format}`.
  - Nicht geeignet, dann über `ApiResponder`:
    - Header, die von Laufzeitwerten abhängen (201 mit `Location` → `created()`)
    - Status, der vom Ergebnis abhängt (z. B. Health 200/503)
    - 204 ohne Body (`noContent()`)
  - Fehler laufen weiter als Exception → Problem Details.
  - Die OpenAPI-Doku (`#[OA\Response]` mit `Model` und Gruppen) bleibt an der Action.
- Validierung per Validator (`#[Assert\...]`), Fehler → HTTP 422.
- Zugriffsschutz per Security (Firewall, `access_control`, Voter). Web: Session + Form-Login. API: JWT, stateless.
- Interfaces für austauschbare Abhängigkeiten (z. B. `App\Health\DatabaseHealthCheckInterface`), damit Tests sie ersetzen können.
- Zeit über `ClockInterface` (Details `.claude/rules/TDD.md`).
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
- Regeln: `.claude/rules/TDD.md`. Feature erst fertig, wenn ein Test es so nutzt wie ein Aufrufer (HTTP-Request für Controller, Service-Aufruf für Services).

## Nachschlagen statt raten
Framework-APIs ändern sich, Trainingswissen kann veraltet sein. Im Projekt nachsehen:
- `bin/console about`: Versionen, Umgebung, Pfade.
- `bin/console debug:router`, `debug:container`, `debug:autowiring <name>`, `debug:config <bundle>`, `config:dump-reference <bundle>`.
- `bin/console lint:container`, `lint:yaml config/` vor dem Ausführen.
- Quellcode und Docblocks unter `vendor/`, `UPGRADE-*.md` der Pakete.
- Fehler: zuerst `var/log/dev.log` lesen, dann Code ändern.
- Doku: https://symfony.com/doc/current/ (Version passend zu `composer.json`, aktuell 8.1).
