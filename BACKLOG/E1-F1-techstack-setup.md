---
id: E1-F1
titel: Aufbau Tech-Stack
epic: E1
status: promptready
voraussetzungen: []
---

# E1-F1: Aufbau Tech-Stack

## User Story
Als Entwickler will ich eine lauffähige, containerisierte Symfony-Umgebung mit allen Komponenten aus dem Tech-Stack (`CLAUDE.md`). Nutzen: sofort testgetrieben Features entwickeln.

## Aufgaben

### 1. Docker / Compose
- [ ] `compose.yaml` mit Services: PHP-FPM, Nginx, PostgreSQL
- [ ] Nginx-Konfiguration: leitet PHP-Requests an PHP-FPM weiter, Document-Root `public/`
- [ ] PHP-Dockerfile: PHP 8.5 FPM, mit Composer
- [ ] PHP-Extensions: `pdo_pgsql`, `intl`, `opcache`, `zip`
- [ ] PostgreSQL-Image: aktuelle stable Major-Version
- [ ] Separate Test-Datenbank (Suffix `_test`)
- [ ] `.env` mit `DATABASE_URL`
- [ ] `.env.test` mit `DATABASE_URL`
- [ ] Secrets nicht committen (`.gitignore`)

### 2. Symfony-Skeleton
- [ ] `symfony/skeleton` installieren, aktuelle Symfony 8.x
- [ ] Kein `webapp`-Pack; Frontend-Pakete folgen in `E2-F1-frontend-setup.md`
- [ ] Symfony-Komponenten installieren: ORM-Pack, Serializer, Validator, Security, Rate Limiter, Uid, Clock, Monolog
- [ ] Maker Bundle installieren (nur dev)
- [ ] Doctrine Migrations konfigurieren
- [ ] Erste (leere) Migration lauffähig

### 3. Auth-Grundlage
- [ ] `lexik/jwt-authentication-bundle` installieren
- [ ] JWT-Schlüsselpaar erzeugen
- [ ] JWT-Keys nicht committen (`.gitignore`)
- [ ] `gesdinet/jwt-refresh-token-bundle` installieren
- [ ] Firewall-Grundgerüst `api` für `/api`, stateless
- [ ] `GET /api/v1/health` und `/api/doc` öffentlich (ohne JWT)

### 4. API-Infrastruktur
- [ ] `nelmio/api-doc-bundle` installieren
- [ ] OpenAPI-Doku unter `/api/doc`
- [ ] `nelmio/cors-bundle` installieren und konfigurieren
- [ ] Erlaubte CORS-Origins per Env-Variable `CORS_ALLOW_ORIGIN`
- [ ] Health-Endpoint `GET /api/v1/health`
- [ ] Health-Endpoint prüft DB-Verbindung
- [ ] Health-Response DB ok: HTTP `200`, `{"status":"ok","database":"ok"}`
- [ ] Health-Response DB-Fehler: HTTP `503`, `{"status":"error","database":"error"}`
- [ ] Health-Endpoint als erster TDD-Test (beide Fälle)

### 5. Qualität & Tests
- [ ] PHPUnit konfigurieren
- [ ] PHPUnit-Suites: Unit, Integration, Functional
- [ ] `dama/doctrine-test-bundle` installieren
- [ ] `zenstruck/foundry` installieren
- [ ] PHPStan mit `phpstan/phpstan-symfony` und `phpstan/phpstan-doctrine`
- [ ] PHPStan-Level 8
- [ ] PHPCS mit PSR-12 (`phpcs.xml.dist`)
- [ ] Composer-Scripts: `test` (PHPUnit), `stan` (PHPStan), `cs` (PHPCS), `cs-fix` (PHPCBF)

## Akzeptanzkriterien
- `docker compose up -d` startet PHP-FPM, Nginx, PostgreSQL ohne Fehler.
- PHP-Version im Container: 8.5.
- Symfony-Version: 8.x.
- `GET /api/v1/health` ohne JWT, DB erreichbar: HTTP `200`, `Content-Type: application/json`, Body `{"status":"ok","database":"ok"}`.
- `GET /api/v1/health` ohne JWT, DB nicht erreichbar: HTTP `503`, `Content-Type: application/json`, Body `{"status":"error","database":"error"}`.
- `GET /api/doc` ohne JWT: HTTP `200` mit OpenAPI-Dokumentation.
- CORS-Origins aus `CORS_ALLOW_ORIGIN` wirksam.
- `composer test` im Container: grün, Suites Unit, Integration, Functional vorhanden.
- `composer stan` im Container: Level 8, 0 Fehler.
- `composer cs` im Container: 0 Verstöße.
- `doctrine:migrations:migrate` läuft gegen PostgreSQL ohne Fehler.
- JWT-Keys und Secrets nicht im Git.

## Entscheidungen
- Webserver? → Nginx + PHP-FPM
- PHP-Version? → 8.5
- Symfony-Version? → aktuelle 8.x
- PostgreSQL-Version? → aktuelle stable
- PHPStan-Level? → 8
- Werkzeug für Befehle? → Composer-Scripts
- Health-Response? → mit DB-Check, `{"status":"ok","database":"ok"}`
- Health-Zugriff? → öffentlich, ohne JWT
- CORS-Origins? → per Env-Variable `CORS_ALLOW_ORIGIN`
- PHPUnit-Suites? → Unit, Integration, Functional
- Health bei DB-Fehler? → HTTP `503`, Body `{"status":"error","database":"error"}`

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

## Developer-Prompt
```text
ZIEL
Lauffähige, containerisierte Symfony-8.x-Umgebung (PHP 8.5, PostgreSQL) mit allen Komponenten aus dem Tech-Stack. Erster Endpoint: GET /api/v1/health, testgetrieben.

KONTEXT
- Projekt-Root: /Users/mikejastrow/agan (bisher kein Code).
- Tech-Stack: CLAUDE.md. Nur dort gelistete Komponenten verwenden.
- Backlog-Item: BACKLOG/E1-F1-techstack-setup.md (nur lesen).
- Roadmap: BACKLOG/roadmap.md. API-Pfad /api/v1/..., REST mit eigenen Controllern + DTOs, keine API Platform.
- Frontend-Pakete (Twig, Form, AssetMapper, Stimulus, Turbo) NICHT hier, folgen in BACKLOG/E2-F1-frontend-setup.md.
- Voraussetzungen: keine.

SCHRITT 0: KOMPATIBILITÄT PRÜFEN (vor jeder Installation)
- Für jedes Zusatzpaket prüfen, ob eine Version mit Symfony 8.x und PHP 8.5 kompatibel ist (composer.json-Constraints der Pakete, z. B. per `composer show -a <paket>` bzw. Packagist):
  lexik/jwt-authentication-bundle, gesdinet/jwt-refresh-token-bundle, nelmio/api-doc-bundle, nelmio/cors-bundle, zenstruck/foundry, dama/doctrine-test-bundle, phpstan/phpstan-symfony, phpstan/phpstan-doctrine, squizlabs/php_codesniffer.
- Bei Inkompatibilität eines Pakets: STOPPEN, nichts installieren, Rückfrage mit Paketname, geprüfter Version und Konflikt.
- Keine Workarounds (kein --ignore-platform-reqs, keine Dev-Branches, keine Ersatzpakete) ohne Rückfrage.

AUFGABEN
1. Docker / Compose
   1.1 compose.yaml mit Services: PHP-FPM, Nginx, PostgreSQL.
   1.2 Nginx-Konfiguration: PHP-Requests an PHP-FPM, Document-Root public/.
   1.3 PHP-Dockerfile: PHP 8.5 FPM, mit Composer.
   1.4 PHP-Extensions: pdo_pgsql, intl, opcache, zip.
   1.5 PostgreSQL-Image: aktuelle stable Major-Version.
   1.6 Separate Test-Datenbank (Suffix _test).
   1.7 .env und .env.test mit DATABASE_URL.
   1.8 Secrets nicht committen (.gitignore).
2. Symfony-Skeleton
   2.1 symfony/skeleton, aktuelle Symfony 8.x. Kein webapp-Pack.
   2.2 Installieren: symfony/orm-pack, symfony/serializer, symfony/validator, symfony/security-bundle, symfony/rate-limiter, symfony/uid, symfony/clock, symfony/monolog-bundle.
   2.3 symfony/maker-bundle nur dev.
   2.4 Doctrine Migrations konfigurieren, erste (leere) Migration lauffähig.
3. Auth-Grundlage
   3.1 lexik/jwt-authentication-bundle installieren, JWT-Schlüsselpaar erzeugen.
   3.2 JWT-Keys nicht committen (.gitignore).
   3.3 gesdinet/jwt-refresh-token-bundle installieren.
   3.4 Firewall "api" für /api, stateless.
   3.5 GET /api/v1/health und /api/doc öffentlich (ohne JWT).
4. API-Infrastruktur
   4.1 nelmio/api-doc-bundle, OpenAPI-Doku unter /api/doc.
   4.2 nelmio/cors-bundle, erlaubte Origins per Env-Variable CORS_ALLOW_ORIGIN.
   4.3 Health-Endpoint GET /api/v1/health mit DB-Verbindungsprüfung.
   4.4 Health-Endpoint als erster TDD-Test, beide Fälle (DB ok / DB-Fehler).
5. Qualität & Tests
   5.1 PHPUnit mit Suites Unit, Integration, Functional.
   5.2 dama/doctrine-test-bundle, zenstruck/foundry installieren.
   5.3 PHPStan Level 8 mit phpstan/phpstan-symfony und phpstan/phpstan-doctrine.
   5.4 PHPCS PSR-12 (phpcs.xml.dist).
   5.5 Composer-Scripts: test (PHPUnit), stan (PHPStan), cs (PHPCS), cs-fix (PHPCBF).

ENTSCHEIDUNGEN / VORGABEN
- Webserver: Nginx + PHP-FPM.
- PHP 8.5, Symfony aktuelle 8.x, PostgreSQL aktuelle stable.
- PHPStan-Level 8.
- Befehle über Composer-Scripts.
- Health öffentlich, ohne JWT.
- Health DB ok: HTTP 200, {"status":"ok","database":"ok"}.
- Health DB-Fehler: HTTP 503, {"status":"error","database":"error"}.
- CORS-Origins per Env-Variable CORS_ALLOW_ORIGIN.
- PHPUnit-Suites: Unit, Integration, Functional.

AKZEPTANZKRITERIEN
- docker compose up -d startet PHP-FPM, Nginx, PostgreSQL ohne Fehler.
- PHP-Version im Container: 8.5. Symfony-Version: 8.x.
- GET /api/v1/health ohne JWT, DB erreichbar: HTTP 200, Content-Type application/json, Body {"status":"ok","database":"ok"}.
- GET /api/v1/health ohne JWT, DB nicht erreichbar: HTTP 503, Content-Type application/json, Body {"status":"error","database":"error"}.
- GET /api/doc ohne JWT: HTTP 200 mit OpenAPI-Dokumentation.
- CORS-Origins aus CORS_ALLOW_ORIGIN wirksam.
- composer test im Container: grün, Suites Unit, Integration, Functional vorhanden.
- composer stan im Container: Level 8, 0 Fehler.
- composer cs im Container: 0 Verstöße.
- doctrine:migrations:migrate läuft gegen PostgreSQL ohne Fehler.
- JWT-Keys und Secrets nicht im Git.

VORGEHEN
- TDD gemäß .claude/rules/TDD.md.
- Code-Style gemäß .claude/rules/code_style.md.
- Best Practices gemäß .claude/skills/best_practice.md.

ABSCHLUSS
- PHPUnit, PHPStan, PHPCS grün (composer test, composer stan, composer cs im Container).

VERBOTE
- Keine Änderungen an BACKLOG/.
- Keine neuen Komponenten außerhalb des Tech-Stacks (CLAUDE.md) ohne Rückfrage.
```
