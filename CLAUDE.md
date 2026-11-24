Verwende die Agents, skills und rules die du unter .claude findest.

## Backlog: Schreibrecht und Ablauf

**Schreibrecht:** Nur der Agent `po_assistent` darf Dateien in `BACKLOG/` anlegen, ändern oder löschen. Der Haupt-Agent und alle anderen Agents (`orchestrierer`, `implementor`, Reviewer usw.) lesen nur. Änderungswünsche an Backlog-Dateien (auch Status `mergerequest`/`finished`) gehen immer als Auftrag an `po_assistent`. Es läuft immer nur eine Instanz von `po_assistent`; nie parallel starten. Beim Starten anderer Agents ausdrücklich angeben: „Keine Änderungen an `BACKLOG/`.“

**Properties** stehen im YAML-Frontmatter jeder Backlog-Datei (`id`, `titel`, `epic`, `status`, `voraussetzungen`; Format: `.claude/agents/po_assistent.md`).

**Status** (Feld `status` im Frontmatter):
- `Neu` – neue, ungeprüfte Datei
- `Offen` – geprüft, aber offene Fragen oder ungenaue Beschreibung
- `promptready` – geprüft, alles klar, Developer-Prompt steht in der Datei
- `mergerequest` – umgesetzt, in der Review-Phase
- `finished` – umgesetzt und fertig

**Ablauf:**
1. Neues Feature geplant → Haupt-Agent startet `po_assistent` mit Auftrag „Anlegen“ (Rohtext, Epic, Dateiname). Er legt `BACKLOG/<Epic>-<Feature>-<slug>.md` mit Status `Neu` an und prüft sie direkt.
2. Direkt nach jeder Änderung an einer Backlog-Datei (z. B. User hat Fragen beantwortet) → Haupt-Agent startet `po_assistent` mit Auftrag „Prüfen“ und dem Dateipfad.
3. `po_assistent` prüft Stil (Caveman: faktisch, keine Prosa/Füllwörter), Vollständigkeit und offene Fragen, schreibt umgeschriebenen Text, Fragen, Status (`Offen`/`promptready`) und bei Klarheit den Developer-Prompt in die Datei.
4. Haupt-Agent zeigt dem User Status und offene Fragen.
5. User beantwortet Fragen in der Datei → weiter bei Schritt 2.
6. Status `promptready` → Developer-Prompt an einen Developer-Agent (z. B. `implementor`) übergeben.
7. Umsetzung im Review → `po_assistent` setzt auf Auftrag `mergerequest`; Review bestanden → auf Auftrag `finished`.

## TechStack
Verwende ausschließlich die hier im TechStack angegebenen Komponenten, frage für neues nach.

**Basis**
Docker, Compose, Nginx (Webserver) + PHP-FPM, Composer (inkl. Composer-Scripts für Befehle, kein `make`), Symfony, PHP, PostgreSQL, JWT (Lexik), Symfony Authenticator (standard), Migrations Doctrine, PHPUnit, PHPStan, PHP CodeSniffer PHPCSStanddards PSR12

**Versionen**
- PHP 8.5 (FPM)
- Symfony 8.x (aktuelle)
- PostgreSQL: aktuelle stabile Major-Version
- PHPStan Level 8

**Symfony-Komponenten**
- Doctrine ORM (`symfony/orm-pack`) – Entities, Repositories
- Serializer (`symfony/serializer`) – JSON rein/raus, Serialisierungsgruppen
- Validator (`symfony/validator`) – Request-Validierung (422)
- `#[MapRequestPayload]` / `#[MapQueryString]` – Request → DTO
- Security Bundle – Firewall, Voter, Rollenhierarchie
- Rate Limiter (`symfony/rate-limiter`) – Login-Throttling
- Uid (`symfony/uid`) – UUIDs als Ressourcen-IDs
- Clock (`symfony/clock`) – testbare Zeit
- Monolog – Logging
- Maker Bundle (nur dev) – Code-Generierung

**Zusatzpakete**
- `gesdinet/jwt-refresh-token-bundle` – Refresh-Tokens
- `nelmio/api-doc-bundle` – OpenAPI-Dokumentation
- `nelmio/cors-bundle` – CORS
- `zenstruck/foundry` – Testdaten / Fixtures
- `dama/doctrine-test-bundle` – Test-Isolation per Transaktion
- `phpstan/phpstan-symfony`, `phpstan/phpstan-doctrine` – PHPStan-Erweiterungen

**API-Stil:** REST / RESTful, keine API Platform (eigene Controller + DTOs).

**Frontend (Variante A, serverseitig im selben Projekt)**
- Twig (`symfony/twig-bundle`) – Templates
- Form (`symfony/form`) – Formulare inkl. CSRF-Schutz
- AssetMapper (`symfony/asset-mapper`) – JS/CSS ohne Node und ohne Build
- Stimulus (`symfony/stimulus-bundle`) – kleine JS-Controller
- Turbo (`symfony/ux-turbo`) – Seitenwechsel und Teil-Updates ohne Reload
- Login fürs Web: Session + Formular-Login (Standard-Authenticator); JWT nur für `/api`
- CSS-Framework: offen (siehe `BACKLOG/E2-F1-frontend-setup.md`)

## Projektstruktur

- `CLAUDE.md` – Projektanweisungen (diese Datei)
- `glossar.md` – Fachbegriffe / Domänenglossar
- `BACKLOG/` – Backlog-Items / User Stories

### `.claude/`
- `eval_and_grading.md` – Bewertungs- und Evaluationskriterien

**Agents** (`.claude/agents/`)
- `orchestrierer.md` – Orchestrierer
- `po_assistent.md` – PO-Assistent
- `symfony_architect.md` – Symfony-Architekt
- `implementor.md` – Implementor
- `php_unit.md` – PHPUnit / Tests

**Reviewer-Agents** (`.claude/agents/reviewer/`)
- `main_reviewer.md` – Haupt-Reviewer
- `architecture.md` – Architektur
- `clean_coude.md` – Clean Code
- `design.md` – Design
- `security.md` – Security
- `testquality.md` – Testqualität

**Rules** (`.claude/rules/`)
- `TDD.md` – Test-Driven Development
- `code_style.md` – Code Style

**Skills** (`.claude/skills/`)
- `best_practice.md` – Best Practices
- `commit.md` – Commit-Vorgehen
