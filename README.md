# AGAN

Symfony-API (REST, JWT) mit PostgreSQL, Nginx + PHP-FPM, alles im Docker-Compose-Setup.

## Start

```bash
docker compose up -d
docker compose exec -T php composer install
docker compose exec -T php php bin/console doctrine:migrations:migrate -n
```

Die Migrationen legen Demo-Daten an: 12 Smartphones (Apple, Samsung, Google, Xiaomi, Fairphone) mit Stammdaten
(`migrations/Version20261129160000.php`). Vorhandene Stammdaten werden mitgenutzt; in der Testumgebung entfällt der Schritt.

## URLs (dev)

Ports lassen sich über `.env.local` ändern (`HTTP_PORT`, `ADMINER_PORT`, `MAILPIT_PORT`, `SELENIUM_VNC_PORT`).

| Was | URL | Hinweis |
|---|---|---|
| Shop (Startseite, Warenliste) | http://localhost:8080/ | Gast, Session-Warenkorb |
| Ware (Detail) | http://localhost:8080/waren/{id} | |
| Warenkorb | http://localhost:8080/warenkorb | |
| Bestellung | http://localhost:8080/bestellung | Gast-Bestellung (Demo) |
| Admin-Login | http://localhost:8080/admin/login | `login` / `login1234!` |
| Admin: Waren | http://localhost:8080/admin/waren | Liste, Neu, Bearbeiten, Löschen |
| OpenAPI / Swagger-UI | http://localhost:8080/api/doc | |
| OpenAPI als JSON | http://localhost:8080/api/doc.json | z. B. für Import in Tools |
| API-Basis | http://localhost:8080/api/v1 | REST, JWT (Bearer) |
| Health-Check | http://localhost:8080/api/v1/health | |
| Mailpit (Webmail) | http://localhost:8025 | `login` / `login1234!`; alle Mails der App (Registrierung, Passwort-Reset) |
| Adminer (DB-UI) | http://localhost:8081 | System **PostgreSQL**, Server `database`, `login` / `login1234!`, Datenbank `app` |
| Selenium noVNC | http://localhost:7900 | Passwort `login1234!` (kein Benutzername); Browser der Acceptance-Tests live ansehen |
| PostgreSQL direkt | `localhost:<port>` | Port: `docker compose port database 5432` |

Seiten aus Mail-Links: `/registrierung/bestaetigen` (E-Mail bestätigen), `/passwort-zuruecksetzen` (Passwort-Reset).

### API-Endpunkte (Überblick)

Vollständig mit Schemas: Swagger-UI unter `/api/doc` oder Postman (siehe unten).

| Bereich | Endpunkte |
|---|---|
| Öffentlich (Katalog) | `GET /api/v1/{articles,product-types,manufacturers,product-models,product-versions,colors}` und `.../{id}` |
| Customer-Auth | `POST /api/v1/customers` (Registrierung), `POST /api/v1/customers/verify-email`, `.../verify-email/resend`, `POST /api/v1/auth/login`, `.../token/refresh`, `.../logout`, `.../password-reset`, `.../password-reset/confirm` |
| Customer-Konto | `GET/PATCH/DELETE /api/v1/me`, `PUT /api/v1/me/password` |
| Warenkorb | `GET/POST /api/v1/me/carts`, `GET/DELETE /api/v1/me/carts/{id}`, `POST .../{id}/items`, `DELETE .../{id}/items/{itemId}` |
| Bestellung | `POST /api/v1/me/orders`, `POST .../{id}/complete`, `DELETE .../{id}` |
| Admin-Auth | `POST /api/v1/admin/login`, `.../token/refresh`, `.../logout`, `GET /api/v1/admin/me` |
| Admin-Pflege (CRUD) | `GET/POST /api/v1/admin/{articles,product-types,product-attributes,manufacturers,product-models,product-versions,colors}`, `GET/PUT/DELETE .../{id}` |

## Befehle

Alle PHP-Befehle laufen im Container: Präfix `docker compose exec -T php`.

### Docker

| Befehl | Zweck |
|---|---|
| `docker compose up -d` | alle Dienste starten (App, DB, Mailpit, Adminer, Selenium) |
| `docker compose down` | stoppen; `down -v` löscht zusätzlich die Datenbank |
| `docker compose ps` | Status der Dienste |
| `docker compose logs -f php nginx` | Logs verfolgen |
| `docker compose build php` | PHP-Image neu bauen (nach Änderung in `docker/php`) |
| `docker compose exec php sh` | Shell im PHP-Container |

### Composer-Scripts

| Befehl | Zweck |
|---|---|
| `composer install` | Abhängigkeiten installieren (inkl. Cache leeren, Assets, Importmap) |
| `composer test` | alle Tests: PHPUnit + Codeception |
| `composer test:phpunit` | nur PHPUnit (legt vorher Test-DB, Migrationen, JWT-Keys an) |
| `composer test:codecept` | nur Codeception-Acceptance (braucht laufendes `selenium`) |
| `composer test-setup` | nur Test-DB + Migrationen + JWT-Keys für `test` |
| `composer stan` | PHPStan (Level 8) |
| `composer cs` | Code-Style prüfen (PSR-12) |
| `composer cs-fix` | Code-Style automatisch korrigieren |
| `composer audit` | Sicherheitslücken in PHP-Abhängigkeiten prüfen |

Einzelne Tests: `vendor/bin/phpunit --filter WarenkorbApiTest` bzw. `vendor/bin/codecept run Acceptance <Datei>Cest`.

Volles Quality-Gate (Tests, Stan, CS, Audit, Schema) vom Host: `.claude/scripts/gates.sh` → Ergebnis in `var/qa/gates.txt`;
`.claude/scripts/gates.sh --check` prüft, ob das Ergebnis zum aktuellen Code passt.

### Symfony-Console (`php bin/console …`)

| Befehl | Zweck |
|---|---|
| `doctrine:migrations:migrate -n` | Migrationen ausführen |
| `doctrine:migrations:status` | Stand der Migrationen |
| `doctrine:migrations:diff` | neue Migration aus Entity-Änderungen erzeugen |
| `doctrine:schema:validate` | Mapping und DB-Schema prüfen |
| `lexik:jwt:generate-keypair --skip-if-exists` | JWT-Schlüssel erzeugen |
| `security:hash-password` | Passwort-Hash erzeugen (Admin, siehe unten) |
| `debug:router` | alle Routen anzeigen |
| `cache:clear` | Cache leeren |
| `importmap:install` | Frontend-Pakete (Bootstrap, Stimulus, Turbo) laden |
| `importmap:outdated` / `importmap:audit` | Frontend-Pakete prüfen |

## Admin-Zugang

Es gibt genau einen Admin-Zugang, konfiguriert über Umgebungsvariablen. Er wird von allen Admins geteilt;
es gibt keine Zuordnung, wer was geändert hat. Ohne gesetzten Hash ist der Admin-Login gesperrt.

1. Hash erzeugen:
   ```bash
   docker compose exec -T php php bin/console security:hash-password '<passwort>' 'Symfony\Component\Security\Core\User\InMemoryUser' -n
   ```
2. In `.env.local` (dev: `.env.dev.local`, sonst überschreibt `.env.dev` den Wert) eintragen, Hash in einfachen Anführungszeichen (wegen `$`):
   ```dotenv
   ADMIN_USERNAME=admin
   ADMIN_PASSWORD_HASH='<hash>'
   ```
   `ADMIN_USERNAME` darf nicht leer und keine UUID sein. Der Login ignoriert Groß-/Kleinschreibung des Benutzernamens.
3. Login: `POST /api/v1/admin/login` mit `{"username": "...", "password": "..."}`.

### Passwort wechseln

Neuen Hash in `.env.local` setzen. Bestehende Refresh-Tokens bleiben bis zu 30 Tage gültig.
Alle Admin-Sitzungen sofort beenden:

- `ADMIN_USERNAME` mitändern (alte Refresh-Tokens passen dann zu keinem Admin mehr), oder
- die Admin-Zeilen in `refresh_tokens` löschen:
  ```sql
  DELETE FROM refresh_tokens WHERE username = 'admin';
  ```
  (`username` = bisheriger Wert von `ADMIN_USERNAME`, so wie er beim Login ermittelt wurde.)


## Demo-Zugänge / Logins (nur dev)

Nur Dev (`APP_ENV=dev` bzw. Dev-Dienste aus `compose.override.yaml`); öffentliche Demo-Werte, keine echten Secrets.
Überall gilt **`login` / `login1234!`**. Ausnahme Customer: Der Login braucht eine E-Mail-Adresse.

| Wo | Benutzer | Passwort |
|---|---|---|
| Admin (Web `/admin/login` und API `POST /api/v1/admin/login`) | `login` | `login1234!` |
| Customer (API `POST /api/v1/auth/login`) | `login@agan.localhost` (zweiter: `login2@agan.localhost`) | `login1234!` |
| Adminer (http://localhost:8081, Server `database`) | `login` | `login1234!` |
| Mailpit (http://localhost:8025) | `login` | `login1234!` |
| Selenium noVNC (http://localhost:7900) | – | `login1234!` |
| PostgreSQL direkt (`psql`, `docker compose port database 5432`) | `login` | `login1234!` |

Die App selbst und die Tests verbinden sich weiter mit dem DB-Benutzer `app`/`app`. Die Rolle `login` ist Mitglied von `app`
(gleiche Rechte, kein Superuser) und wird von `docker/postgres/init/10-login-rolle.sql` angelegt – automatisch nur bei
neuem DB-Volume. Bestehendes Volume einmalig nachziehen:

```bash
docker compose up -d
docker compose exec -T database psql -U app -d app -f /docker-entrypoint-initdb.d/10-login-rolle.sql
```

Bestehende Dev-Datenbanken mit den alten Demo-Customern (`demo@…`) stellt die Migration `Version20261130120000` um
(`doctrine:migrations:migrate -n`).

- Der Admin kommt aus `.env.dev`. Rangfolge: `.env.dev.local` > `.env.dev` > `.env.local` > `.env`. Eigener Admin: in `.env.dev.local` setzen.
- Die Demo-Customer legen die Migrationen `Version20261129170000` (anlegen) und `Version20261130120000` (Umstellung auf `login@…`) an (nur dev, bestätigt). Zurücksetzen:
  ```bash
  docker compose exec -T php php bin/console doctrine:migrations:execute 'DoctrineMigrations\Version20261129170000' --down -n
  docker compose exec -T php php bin/console doctrine:migrations:execute 'DoctrineMigrations\Version20261129170000' --up -n
  ```
- Ist die E-Mail bereits (unbestätigt) registriert, greift `ON CONFLICT DO NOTHING`; der Login scheitert dann, bis die Zeile gelöscht wird.
- Außerhalb `dev` lehnt der Login die Demo-Zugänge zusätzlich ab (Demo-Customer anhand der festen IDs, Admin anhand des Demo-Hashes; generische 401). Das gilt auch bei Token und Refresh.

## Deployment (prod)

- `APP_ENV=prod` ist Pflicht; ohne Angabe gilt der Default `dev` aus `.env`.
- `composer dump-env prod` ausführen; `.env.dev` nicht ins Produktions-Image aufnehmen.
- Nie eine Dev-Datenbank oder einen Dev-Dump nach prod kopieren (enthält Demo-Customer).
- Nie den Demo-Admin-Hash aus `.env.dev` in eine Prod-Konfiguration übernehmen; eigenen Hash erzeugen (siehe Admin-Zugang).

## Postman

Dateien: `postman/agan.postman_collection.json` und `postman/agan-local.postman_environment.json` (nur Demo-Werte, keine echten Secrets).

1. In Postman beide Dateien importieren (Import → Dateien).
2. Oben rechts das Environment **agan local** wählen (`baseUrl` = `http://localhost:8080`, Demo-Zugänge siehe oben).
3. Reihenfolge:
   - Anmelden: `Auth / Customer-Login` und `Admin / Admin-Login`. Die Scripts schreiben `customerToken`/`customerRefreshToken` bzw. `adminToken`/`adminRefreshToken` ins Environment; die Ordner-Auth (Bearer) nutzt sie automatisch.
   - `Waren-Pflege`: Unterordner von oben nach unten anlegen (Warentypen, Eigenschaften, Hersteller, Modelle, Versionen, Farben, Waren); die IDs landen in Variablen (`productTypeId` … `articleId`, `articleRevision`). Zum Schluss `Aufräumen (Löschen)`.
   - `Katalog` (öffentlich, setzt `articleId`), dann `Warenkorb`, dann `Bestellung`.
4. Das Token gilt 15 Minuten. Danach `Auth / Customer-Refresh` bzw. `Admin / Admin-Refresh` senden; sie überschreiben die Token-Variable.
5. Mail-Abläufe (Registrierung, E-Mail bestätigen, Passwort-Reset): Mails liegen in Mailpit (http://localhost:8025, Login `login` / `login1234!`). Die Parameter des Links (`id`, `purpose`, `nonce`, `expires`, `token`, `signature`) bzw. der Reset-Token von Hand in die Variablen `verifyId` … `verifySignature` bzw. `resetToken` eintragen; die Beschreibung am Request nennt den Schritt.
6. Login-Throttling: 5 Fehlversuche je 15 Minuten; danach kurz warten.
7. `Customer / Konto löschen` entfernt den Demo-Customer (Zurücksetzen siehe Demo-Zugänge).

Der Test `tests/Integration/Postman/PostmanCollectionMatchesRoutesTest.php` stellt sicher, dass jede Route unter `/api/v1` in der Collection vorkommt.

## Fokus

Der Fokus lag auf der Entwicklung vom Backend Symfony mit Best Practice und neuesten Features & Versionen. 
Zudem ein Balancing von Agenten, um mit Claude Pro Account einen Warenkorb bauen zu lassen.
Zum Beispiel gab es am Anfang zu viele Loops zwischen einem Testschreiber und PHP-Symfony-Developer,
und ein paar anderen Agenten, dass die Session-Tokens sehr schnell weg waren.
