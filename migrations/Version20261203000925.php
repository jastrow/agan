<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Demo logins: two confirmed demo customers, only with APP_ENV=dev (never test, never prod).
 *
 * - Idempotent via ON CONFLICT DO NOTHING; an already registered (unconfirmed) email stays unchanged.
 * - Password `login1234!` is a public demo password, not a real secret.
 */
final class Version20261203000925 extends AbstractMigration
{
    private const string PASSWORD_HASH = '$2y$13$7w9cU6zrE9O9Mi1/3xUe/eJsnV2ECp8fON0iPrii7ShzVawVw7Xcm';

    /** @var list<array{string, string, string, string, string}> ID, email, salutation, first name, last name */
    private const array CUSTOMERS = [
        ['019ad000-0000-7000-8000-000000000901', 'login@agan.localhost', 'frau', 'Demo', 'Kundin'],
        ['019ad000-0000-7000-8000-000000000902', 'login2@agan.localhost', 'herr', 'Demo', 'Kunde'],
    ];

    public function getDescription(): string
    {
        return 'Demo logins: demo customers (dev only)';
    }

    public function up(Schema $schema): void
    {
        if (!$this->isDevEnvironment()) {
            $this->write('Demo customers skipped outside dev.');

            return;
        }

        foreach (self::CUSTOMERS as [$id, $email, $salutation, $firstName, $lastName]) {
            $this->addSql(
                'INSERT INTO customer (id, email, password, salutation, first_name, last_name, birthday, verified)'
                . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT DO NOTHING',
                [$id, $email, self::PASSWORD_HASH, $salutation, $firstName, $lastName, '1990-01-01', true],
            );
        }
    }

    public function down(Schema $schema): void
    {
        if (!$this->isDevEnvironment()) {
            return;
        }

        $this->addSql(
            'DELETE FROM customer c WHERE c.id IN (?) AND NOT EXISTS (SELECT 1 FROM orders b WHERE b.customer_id = c.id)',
            [array_column(self::CUSTOMERS, 0)],
            [ArrayParameterType::STRING],
        );
    }

    private function isDevEnvironment(): bool
    {
        return ($_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? null) === 'dev';
    }
}
