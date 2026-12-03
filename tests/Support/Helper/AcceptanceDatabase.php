<?php

declare(strict_types=1);

namespace App\Tests\Support\Helper;

use App\Kernel;
use Codeception\Exception\ModuleConfigException;
use Codeception\Module;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Dotenv\Dotenv;

/**
 * Own test database for acceptance tests: create, migrate, empty before every test.
 * The Nginx test server (APP_ENV=test, same TEST_TOKEN) accesses the same database.
 */
// Codeception requires the hook names with an underscore.
// phpcs:disable PSR2.Methods.MethodDeclaration.Underscore
final class AcceptanceDatabase extends Module
{
    /** @var list<string> */
    protected array $requiredFields = ['test_token'];

    private ?Kernel $kernel = null;

    /**
     * @param array<string, mixed> $settings
     */
    public function _beforeSuite(array $settings = []): void
    {
        $token = (string) $this->_getConfig('test_token');
        foreach (['APP_ENV' => 'test', 'TEST_TOKEN' => $token] as $name => $value) {
            $_SERVER[$name] = $_ENV[$name] = $value;
            putenv($name . '=' . $value);
        }

        (new Dotenv())->bootEnv(dirname(__DIR__, 3) . '/.env');

        $kernel = new Kernel('test', (bool) $_SERVER['APP_DEBUG']);
        $kernel->boot();
        $this->kernel = $kernel;

        $this->checkDatabase();
        $this->console('doctrine:database:create', ['--if-not-exists' => true]);
        $this->console('doctrine:migrations:migrate', ['--allow-no-migration' => true]);
    }

    public function _before(\Codeception\TestInterface $test): void
    {
        $connection = $this->connection();
        $schemaManager = $connection->createSchemaManager();
        $tables = [];
        foreach ($schemaManager->listTableNames() as $name) {
            if ('doctrine_migration_versions' !== $name) {
                $tables[] = $connection->quoteSingleIdentifier($name);
            }
        }

        if ([] !== $tables) {
            $connection->executeStatement('TRUNCATE ' . implode(', ', $tables) . ' RESTART IDENTITY CASCADE');
        }

        $this->entityManager()->clear();
    }

    public function _afterSuite(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
    }

    private function checkDatabase(): void
    {
        $token = (string) $this->_getConfig('test_token');
        $name = $this->connection()->getParams()['dbname'] ?? '';
        $name = is_string($name) ? $name : '?';
        $safe = 'test' === $this->kernel?->getEnvironment()
            && '' !== $token
            && str_ends_with($name, '_test' . $token);
        if (!$safe) {
            throw new ModuleConfigException(self::class, 'Unsichere Datenbank für Akzeptanztests: ' . $name);
        }
    }

    /**
     * @param array<string, mixed> $options
     */
    private function console(string $command, array $options): void
    {
        $kernel = $this->kernel ?? throw new \LogicException('Kernel nicht gebootet.');
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();
        $input = new ArrayInput(['command' => $command, '--no-interaction' => true] + $options);
        $code = $application->run($input, $output);
        if (0 !== $code) {
            throw new \RuntimeException($command . ' fehlgeschlagen: ' . $output->fetch());
        }
    }

    private function connection(): Connection
    {
        $connection = $this->kernel?->getContainer()->get('doctrine.dbal.default_connection');
        \assert($connection instanceof Connection);

        return $connection;
    }

    private function entityManager(): EntityManagerInterface
    {
        $em = $this->kernel?->getContainer()->get('doctrine.orm.entity_manager');
        \assert($em instanceof EntityManagerInterface);

        return $em;
    }
}
