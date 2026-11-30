<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Demo-Zugänge: zwei bestätigte Demo-Customer, nur bei APP_ENV=dev (nie test, nie prod).
 *
 * - Idempotent per ON CONFLICT DO NOTHING; eine bereits (unbestätigt) registrierte E-Mail bleibt unverändert.
 * - Passwort `Demo-Kunde-2026!` ist ein öffentliches Demo-Passwort, kein echtes Secret.
 */
final class Version20261129170000 extends AbstractMigration
{
    private const string PASSWORT_HASH = '$2y$13$L90fqzk6rQC94iyE8/9b5OOIdsLGSVPJ1OnxjW1VmDt5asM4.vYNO';

    /** @var list<array{string, string, string, string, string}> ID, E-Mail, Anrede, Vorname, Nachname */
    private const array CUSTOMER = [
        ['019ad000-0000-7000-8000-000000000901', 'demo@agan.localhost', 'frau', 'Demo', 'Kundin'],
        ['019ad000-0000-7000-8000-000000000902', 'demo2@agan.localhost', 'herr', 'Demo', 'Kunde'],
    ];

    public function getDescription(): string
    {
        return 'Demo-Zugänge: Demo-Customer (nur Dev)';
    }

    public function up(Schema $schema): void
    {
        if (!$this->istDevUmgebung()) {
            $this->write('Demo-Customer außerhalb von dev übersprungen.');

            return;
        }

        foreach (self::CUSTOMER as [$id, $email, $anrede, $vorname, $nachname]) {
            $this->addSql(
                'INSERT INTO customer (id, email, password, salutation, first_name, last_name, birthday, verified)'
                . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT DO NOTHING',
                [$id, $email, self::PASSWORT_HASH, $anrede, $vorname, $nachname, '1990-01-01', true],
            );
        }
    }

    public function down(Schema $schema): void
    {
        if (!$this->istDevUmgebung()) {
            return;
        }

        $this->addSql(
            'DELETE FROM customer c WHERE c.id IN (?) AND NOT EXISTS (SELECT 1 FROM bestellung b WHERE b.customer_id = c.id)',
            [array_column(self::CUSTOMER, 0)],
            [ArrayParameterType::STRING],
        );
    }

    private function istDevUmgebung(): bool
    {
        return ($_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? null) === 'dev';
    }
}
