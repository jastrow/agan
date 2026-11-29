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
2. In `.env.local` eintragen, Hash in einfachen Anführungszeichen (wegen `$`):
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

## Fokus

Der Fokus lag auf der Entwicklung vom Backend Symfony mit Best Practice und neuesten Features & Versionen. 
Zudem ein Balancing von Agenten, um mit Claude Pro Account einen Warenkorb bauen zu lassen.
Zum Beispiel gab es am Anfang zu viele Loops zwischen einem Testschreiber und PHP-Symfony-Developer,
und ein paar anderen Agenten, dass die Session-Tokens sehr schnell weg waren.
