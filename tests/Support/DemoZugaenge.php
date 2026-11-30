<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\DBAL\Connection;
use Doctrine\Migrations\AbstractMigration;
use Psr\Log\NullLogger;

/**
 * Demo-Zugänge der Dev-Umgebung (`.env.dev`, Migration Version20261129170000); öffentlich, keine echten Secrets.
 */
final class DemoZugaenge
{
    public const string ADMIN_USERNAME = 'admin';
    public const string ADMIN_PASSWORD = 'Demo-Admin-2026!';
    public const string CUSTOMER_EMAIL = 'demo@agan.localhost';
    public const string CUSTOMER2_EMAIL = 'demo2@agan.localhost';
    public const string CUSTOMER_PASSWORD = 'Demo-Kunde-2026!';
    public const string CUSTOMER_ID = '019ad000-0000-7000-8000-000000000901';
    public const string CUSTOMER2_ID = '019ad000-0000-7000-8000-000000000902';
    public const string MIGRATION_KLASSE = 'DoctrineMigrations\\Version20261129170000';
    public const string MIGRATION_DATEI = __DIR__ . '/../../migrations/Version20261129170000.php';

    /**
     * Lädt die Demo-Migration (liegt außerhalb des Autoloads) und instanziiert sie.
     */
    public static function migration(Connection $connection): AbstractMigration
    {
        require_once self::MIGRATION_DATEI;
        /** @var class-string<AbstractMigration> $klasse */
        $klasse = \constant(self::class . '::MIGRATION_KLASSE');

        return new $klasse($connection, new NullLogger());
    }
}
