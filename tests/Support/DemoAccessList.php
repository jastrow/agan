<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\DBAL\Connection;
use Doctrine\Migrations\AbstractMigration;
use Psr\Log\NullLogger;

/** Demo logins of the dev environment (`.env.dev`, migration Version20261203000925); public, no real secrets. */
final class DemoAccessList
{
    public const string ADMIN_USERNAME = 'login';
    public const string ADMIN_PASSWORD = 'login1234!';
    public const string CUSTOMER_EMAIL = 'login@agan.localhost';
    public const string CUSTOMER2_EMAIL = 'login2@agan.localhost';
    public const string CUSTOMER_PASSWORD = 'login1234!';
    public const string CUSTOMER_ID = '019ad000-0000-7000-8000-000000000901';
    public const string CUSTOMER2_ID = '019ad000-0000-7000-8000-000000000902';
    public const string MIGRATION_CLASS = 'DoctrineMigrations\\Version20261203000925';
    public const string MIGRATION_FILE = __DIR__ . '/../../migrations/Version20261203000925.php';
    public const string CONVERSION_CLASS = 'DoctrineMigrations\\Version20261203000926';
    public const string CONVERSION_FILE = __DIR__ . '/../../migrations/Version20261203000926.php';

    /** Loads the demo migration (outside the autoload) and instantiates it. */
    public static function migration(Connection $connection): AbstractMigration
    {
        require_once self::MIGRATION_FILE;
        /** @var class-string<AbstractMigration> $class */
        $class = \constant(self::class . '::MIGRATION_CLASS');

        return new $class($connection, new NullLogger());
    }

    /** Loads the migration that switches existing demo customers to login@… / login1234!. */
    public static function conversion(Connection $connection): AbstractMigration
    {
        require_once self::CONVERSION_FILE;
        /** @var class-string<AbstractMigration> $class */
        $class = \constant(self::class . '::CONVERSION_CLASS');

        return new $class($connection, new NullLogger());
    }
}
