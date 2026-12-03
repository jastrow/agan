Verwende die Agents, Skills und Rules unter `.claude/` (Übersicht für Menschen: `.claude/README.md`).

## Backlog
- Dateien: `BACKLOG/<Epic>-<Feature>-<slug>.md`, Properties im YAML-Frontmatter (`id`, `titel`, `epic`, `status`, `voraussetzungen`).
- **Schreibrecht:** nur Agent `po_assistent` (nie parallel). Einzige Ausnahme: Haupt-Agent setzt Feld `status` auf `mergerequest`/`finished`. Alle anderen Agents nur lesen; beim Starten angeben: „Keine Änderungen an `BACKLOG/`.“
- **Status:** `Neu` (ungeprüft) → `Offen` (offene Fragen) → `promptready` (klar, Developer-Prompt steht) → `mergerequest` (in Review) → `finished`.
- **Ablauf:**
  1. Neues Feature → `po_assistent` „Anlegen“ (Rohtext, Epic, Dateiname).
  2. **User** hat Backlog-Datei geändert / Fragen beantwortet → `po_assistent` „Prüfen“ (Pfad). Nicht nach Änderungen des `po_assistent` selbst.
  3. Status und offene Fragen dem User zeigen.
  4. Status `promptready` → Umsetzung nach Skill `feature-umsetzen`.

## Befehle
- Alles im Container: `docker compose exec -T php <befehl>` (Console: `... php bin/console ...`).
- Qualität: `composer test` (PHPUnit + Codeception), `composer stan`, `composer cs`, `composer cs-fix`.
- Acceptance-Tests (Codeception, WebDriver/Selenium): `docker compose exec -T php vendor/bin/codecept run`.
- Volles Quality-Gate einmal pro Runde: `.claude/scripts/gates.sh` → `var/qa/gates.txt`.

## TechStack
Ausschließlich diese Komponenten; für Neues den User fragen.

**Basis:** Docker, Compose, Nginx + PHP-FPM, Composer (Composer-Scripts, kein `make`), Symfony, PHP, PostgreSQL, JWT (Lexik), Symfony Authenticator, Doctrine Migrations, PHPUnit, Codeception (nur Acceptance-Tests per WebDriver), PHPStan, PHP CodeSniffer (PSR-12).
**Versionen:** PHP 8.5 (FPM), Symfony 8.x (aktuell), PostgreSQL aktuelle stabile Major, PHPStan Level 8.

**Symfony-Komponenten**
- Doctrine ORM (`symfony/orm-pack`), Serializer (Gruppen), Validator (422), `#[MapRequestPayload]` / `#[MapQueryString]`
- Security Bundle – Firewall, Voter; keine Rollen / Rollenhierarchie
- Rate Limiter (Login-Throttling), Uid (UUIDs als IDs), Clock (testbare Zeit), Mailer (Bestätigung, Passwort-Reset), Monolog, Maker Bundle (nur dev)

**Zusatzpakete:** `gesdinet/jwt-refresh-token-bundle`, `nelmio/api-doc-bundle`, `nelmio/cors-bundle`, `zenstruck/foundry`, `dama/doctrine-test-bundle`, `phpstan/phpstan-symfony`, `phpstan/phpstan-doctrine`, `symfonycasts/verify-email-bundle`, `symfonycasts/reset-password-bundle`, `codeception/codeception`, `codeception/module-webdriver`, `codeception/module-asserts` (nur dev).
**Dev-Dienste:** Mailpit, Adminer (DB-Web-UI für PostgreSQL), Selenium mit Chrome (für Codeception-Acceptance) (Compose, nur Dev).
**API-Stil:** REST, keine API Platform (eigene Controller + DTOs).

**Frontend (serverseitig im selben Projekt):** Twig, Form (CSRF), AssetMapper (ohne Node/Build), Asset (`symfony/asset`, u. a. für Swagger-UI), Stimulus, Turbo, Bootstrap 5 (per Importmap); kein jQuery. Web-Login: Session + Formular-Login; JWT nur für `/api`. CSS-Framework: Bootstrap 5 (`BACKLOG/E2-F1-frontend-setup.md`). Code-Bezeichner, Web-URLs, Template-Namen und HTML-IDs englisch (Mapping `glossar.md`), UI-Texte deutsch.
