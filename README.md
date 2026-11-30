# AGAN

Symfony-API (REST, JWT) mit PostgreSQL, Nginx + PHP-FPM, alles im Docker-Compose-Setup.

## Start

```bash
docker compose up -d
docker compose exec -T php composer install
docker compose exec -T php php bin/console doctrine:migrations:migrate -n
```

App: http://localhost:8080, API-Doku: http://localhost:8080/api/doc

Die Migrationen legen Demo-Daten an: 12 Smartphones (Apple, Samsung, Google, Xiaomi, Fairphone) mit Stammdaten
(`migrations/Version20261129160000.php`). Vorhandene Stammdaten werden mitgenutzt; in der Testumgebung entfällt der Schritt.

Qualität (im Container, Präfix `docker compose exec -T php`): `composer test`, `composer stan`, `composer cs`, `composer cs-fix`.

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


## Demo-Zugänge (nur dev)

Nur bei `APP_ENV=dev` (nie test, nie prod); öffentliche Demo-Werte, keine echten Secrets.

| Rolle | Login | Passwort |
|---|---|---|
| Admin | `admin` | `Demo-Admin-2026!` |
| Customer | `demo@agan.localhost` oder `demo2@agan.localhost` | `Demo-Kunde-2026!` |

- Der Admin kommt aus `.env.dev`. Rangfolge: `.env.dev.local` > `.env.dev` > `.env.local` > `.env`. Eigener Admin: in `.env.dev.local` setzen.
- Die Demo-Customer legt die Migration `Version20261129170000` an (nur dev, bestätigt). Zurücksetzen:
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
   - `Waren-Pflege`: Unterordner von oben nach unten anlegen (Warentypen, Eigenschaften, Hersteller, Modelle, Versionen, Farben, Waren); die IDs landen in Variablen (`warentypId` … `wareId`, `wareRevision`). Zum Schluss `Aufräumen (Löschen)`.
   - `Katalog` (öffentlich, setzt `wareId`), dann `Warenkorb`, dann `Bestellung`.
4. Das Token gilt 15 Minuten. Danach `Auth / Customer-Refresh` bzw. `Admin / Admin-Refresh` senden; sie überschreiben die Token-Variable.
5. Mail-Abläufe (Registrierung, E-Mail bestätigen, Passwort-Reset): Mails liegen in Mailpit (http://localhost:8025). Die Parameter des Links (`id`, `purpose`, `nonce`, `expires`, `token`, `signature`) bzw. der Reset-Token von Hand in die Variablen `verifyId` … `verifySignature` bzw. `resetToken` eintragen; die Beschreibung am Request nennt den Schritt.
6. Login-Throttling: 5 Fehlversuche je 15 Minuten; danach kurz warten.
7. `Customer / Konto löschen` entfernt den Demo-Customer (Zurücksetzen siehe Demo-Zugänge).

Der Test `tests/Integration/Postman/PostmanCollectionAbgleichTest.php` stellt sicher, dass jede Route unter `/api/v1` in der Collection vorkommt.

## Fokus

Der Fokus lag auf der Entwicklung vom Backend Symfony mit Best Practice und neuesten Features & Versionen. 
Zudem ein Balancing von Agenten, um mit Claude Pro Account einen Warenkorb bauen zu lassen.
Zum Beispiel gab es am Anfang zu viele Loops zwischen einem Testschreiber und PHP-Symfony-Developer,
und ein paar anderen Agenten, dass die Session-Tokens sehr schnell weg waren.
