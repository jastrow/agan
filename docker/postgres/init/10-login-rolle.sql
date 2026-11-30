-- Nur Dev: Login-Rolle für Adminer (login / login1234!), öffentliches Demo-Passwort, kein Secret.
-- Mitglied der App-Rolle: erbt deren Rechte (Tabellen von app, app_test, ...), ist aber kein Superuser.
-- Läuft automatisch nur bei neuem DB-Volume; bestehendes Volume: siehe README (Logins).
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'login') THEN
        CREATE ROLE login LOGIN PASSWORD 'login1234!';
    ELSE
        ALTER ROLE login LOGIN PASSWORD 'login1234!';
    END IF;
END
$$;
GRANT app TO login;
