<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Demo-Zugänge vereinheitlichen: bestehende Demo-Customer auf `login@agan.localhost` / `login2@agan.localhost`
 * mit Passwort `login1234!` umstellen, nur bei APP_ENV=dev (nie test, nie prod).
 *
 * - Neue Dev-Datenbanken erhalten die Werte schon aus Version20261129170000; das Update ist dann wirkungslos.
 * - Ist die neue E-Mail bereits von einem anderen Customer belegt, bleibt die Zeile unverändert.
 * - Öffentliches Demo-Passwort, kein echtes Secret.
 */
final class Version20261130120000 extends AbstractMigration
{
    private const string PASSWORT_HASH_NEU = '$2y$13$7w9cU6zrE9O9Mi1/3xUe/eJsnV2ECp8fON0iPrii7ShzVawVw7Xcm';
    private const string PASSWORT_HASH_ALT = '$2y$13$L90fqzk6rQC94iyE8/9b5OOIdsLGSVPJ1OnxjW1VmDt5asM4.vYNO';

    /** @var list<array{string, string, string}> ID, E-Mail alt, E-Mail neu */
    private const array CUSTOMER = [
        ['019ad000-0000-7000-8000-000000000901', 'demo@agan.localhost', 'login@agan.localhost'],
        ['019ad000-0000-7000-8000-000000000902', 'demo2@agan.localhost', 'login2@agan.localhost'],
    ];

    public function getDescription(): string
    {
        return 'Demo-Zugänge: Demo-Customer auf login@agan.localhost / login1234! umstellen (nur Dev)';
    }

    public function up(Schema $schema): void
    {
        if (!$this->istDevUmgebung()) {
            $this->write('Demo-Customer außerhalb von dev übersprungen.');

            return;
        }

        foreach (self::CUSTOMER as [$id, , $emailNeu]) {
            $this->aktualisieren(id: $id, email: $emailNeu, hash: self::PASSWORT_HASH_NEU);
        }
    }

    public function down(Schema $schema): void
    {
        if (!$this->istDevUmgebung()) {
            return;
        }

        foreach (self::CUSTOMER as [$id, $emailAlt]) {
            $this->aktualisieren(id: $id, email: $emailAlt, hash: self::PASSWORT_HASH_ALT);
        }
    }

    private function aktualisieren(string $id, string $email, string $hash): void
    {
        $this->addSql(
            'UPDATE customer SET email = ?, password = ? WHERE id = ?'
            . ' AND NOT EXISTS (SELECT 1 FROM customer andere WHERE andere.email = ? AND andere.id <> ?)',
            [$email, $hash, $id, $email, $id],
        );
    }

    private function istDevUmgebung(): bool
    {
        return ($_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? null) === 'dev';
    }
}
