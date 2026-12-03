<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Unify demo logins: switch existing demo customers to `login@agan.localhost` / `login2@agan.localhost`
 * with password `login1234!`, only with APP_ENV=dev (never test, never prod).
 *
 * - New dev databases already get the values from Version20261203000925; the update then has no effect.
 * - If the new email is already taken by another customer, the row stays unchanged.
 * - Public demo password, not a real secret.
 */
final class Version20261203000926 extends AbstractMigration
{
    private const string PASSWORD_HASH_NEW = '$2y$13$7w9cU6zrE9O9Mi1/3xUe/eJsnV2ECp8fON0iPrii7ShzVawVw7Xcm';
    private const string PASSWORD_HASH_OLD = '$2y$13$L90fqzk6rQC94iyE8/9b5OOIdsLGSVPJ1OnxjW1VmDt5asM4.vYNO';

    /** @var list<array{string, string, string}> ID, old email, new email */
    private const array CUSTOMERS = [
        ['019ad000-0000-7000-8000-000000000901', 'demo@agan.localhost', 'login@agan.localhost'],
        ['019ad000-0000-7000-8000-000000000902', 'demo2@agan.localhost', 'login2@agan.localhost'],
    ];

    public function getDescription(): string
    {
        return 'Demo logins: switch demo customers to login@agan.localhost / login1234! (dev only)';
    }

    public function up(Schema $schema): void
    {
        if (!$this->isDevEnvironment()) {
            $this->write('Demo customers skipped outside dev.');

            return;
        }

        foreach (self::CUSTOMERS as [$id, , $newEmail]) {
            $this->update(id: $id, email: $newEmail, hash: self::PASSWORD_HASH_NEW);
        }
    }

    public function down(Schema $schema): void
    {
        if (!$this->isDevEnvironment()) {
            return;
        }

        foreach (self::CUSTOMERS as [$id, $oldEmail]) {
            $this->update(id: $id, email: $oldEmail, hash: self::PASSWORD_HASH_OLD);
        }
    }

    private function update(string $id, string $email, string $hash): void
    {
        $this->addSql(
            'UPDATE customer SET email = ?, password = ? WHERE id = ?'
            . ' AND NOT EXISTS (SELECT 1 FROM customer other WHERE other.email = ? AND other.id <> ?)',
            [$email, $hash, $id, $email, $id],
        );
    }

    private function isDevEnvironment(): bool
    {
        return ($_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? null) === 'dev';
    }
}
