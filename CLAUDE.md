Verwende die Agents, skills und rules die du unter .claude findest.

## Backlog: Schreibrecht und Ablauf

**Schreibrecht:** Nur der Agent `po_assistent` darf Dateien in `BACKLOG/` anlegen, ändern oder löschen. Der Haupt-Agent und alle anderen Agents (`implementer`, `php_unit`, `symfony_architect`, Reviewer usw.) lesen nur. Änderungswünsche an Backlog-Dateien (auch Status `mergerequest`/`finished`) gehen immer als Auftrag an `po_assistent`. Es läuft immer nur eine Instanz von `po_assistent`; nie parallel starten. Beim Starten anderer Agents ausdrücklich angeben: „Keine Änderungen an `BACKLOG/`.“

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
6. Status `promptready` → Umsetzung nach `.claude/agents/orchestrierer.md` (Haupt-Agent liest die Datei vorher): `symfony_architect` → `php_unit` (Red) → `implementer` (Green/Refactor) → `php_unit` (Verifikation) → Quality-Gate → Fachreviewer parallel → `main_reviewer`. Jeder Reviewer läuft pro Feature genau einmal (kein Agenten-Ping-Pong); Nacharbeit prüft der Haupt-Agent selbst.
7. Vor dem Review → `po_assistent` setzt `mergerequest`. Review freigegeben, User-Freigabe und Commit (Skill `commit`, nur auf Auftrag) → `po_assistent` setzt `finished`.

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
- Security Bundle – Firewall, Voter; keine Rollen / Rollenhierarchie
- Rate Limiter (`symfony/rate-limiter`) – Login-Throttling
- Uid (`symfony/uid`) – UUIDs als Ressourcen-IDs
- Clock (`symfony/clock`) – testbare Zeit
- Mailer (`symfony/mailer`) – E-Mail-Versand (Bestätigung, Passwort-Reset)
- Monolog – Logging
- Maker Bundle (nur dev) – Code-Generierung

**Zusatzpakete**
- `gesdinet/jwt-refresh-token-bundle` – Refresh-Tokens
- `nelmio/api-doc-bundle` – OpenAPI-Dokumentation
- `nelmio/cors-bundle` – CORS
- `zenstruck/foundry` – Testdaten / Fixtures
- `dama/doctrine-test-bundle` – Test-Isolation per Transaktion
- `phpstan/phpstan-symfony`, `phpstan/phpstan-doctrine` – PHPStan-Erweiterungen
- `symfonycasts/verify-email-bundle` – signierte Links zur E-Mail-Bestätigung
- `symfonycasts/reset-password-bundle` – Passwort-Reset per Token

**Dev-Dienste**
- Mailpit (Compose-Service, nur Dev) – Mail-Catcher mit Web-UI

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
- `eval_and_grading.md` – nur Hinweis: KI-Agents sollten per Evals getestet werden; in diesem Projekt nicht umgesetzt

**Agents** (`.claude/agents/`, Subagents mit YAML-Frontmatter; Unterordner werden rekursiv erkannt)
- `orchestrierer.md` – Arbeitsanweisung für den Haupt-Agent (bewusst kein Subagent): Reihenfolge und Delegation
- `po_assistent.md` – `po_assistent`: Backlog anlegen/prüfen, Status, Developer-Prompt (einziger Schreiber in `BACKLOG/`)
- `symfony_architect.md` – `symfony_architect`: technischer Entwurf, nur lesend
- `php_unit.md` – `php_unit`: Tests nach TDD, schreibt nur `tests/`
- `implementer.md` – `implementer`: Produktionscode und Konfiguration, keine Tests

**Reviewer-Agents** (`.claude/agents/reviewer/`, alle nur lesend)
- `bewertung.md` – Schweregrade, Befundformat, Urteil, Definition of Done (gemeinsame Grundlage, kein Agent)
- `main_reviewer.md` – `main_reviewer`: Gates, Verifikation, Konsolidierung, Urteil
- `architecture.md` – `architecture_reviewer`: Schichten, Symfony-Konventionen, Doctrine, Tech-Stack
- `clean_code.md` – `clean_code_reviewer`: Lesbarkeit, Namen, Typen, PSR
- `design.md` – `design_reviewer`: REST-API-Design und Web-UI (Twig, Bootstrap, Barrierefreiheit)
- `security.md` – `security_reviewer`: Symfony Security, OWASP, Secrets, Abhängigkeiten
- `testquality.md` – `testquality_reviewer`: AK-Abdeckung, Testebene, Assertions, Isolation

**Rules** (`.claude/rules/`, `.md` werden automatisch geladen)
- `TDD.md` – Test-Driven Development
- `code_style.md` – Code Style (verweist auf die PSR-Texte)
- `PSR-1-basic-coding-standard.txt`, `PSR-12-extended-coding-style-guide.txt` – Standards im Wortlaut (bewusst `.txt`, nur bei Bedarf gelesen)

**Skills** (`.claude/skills/<name>/SKILL.md`)
- `best-practice` – Symfony-Best-Practices für dieses Projekt (in alle Entwicklungs- und Review-Agents vorgeladen)
- `commit` – Commit-Vorgehen und Message-Format (`/commit`)
