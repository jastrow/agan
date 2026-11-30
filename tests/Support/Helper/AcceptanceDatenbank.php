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
 * Eigene Test-Datenbank für Akzeptanztests: anlegen, migrieren, vor jedem Test leeren.
 * Der Nginx-Testserver (APP_ENV=test, gleiches TEST_TOKEN) greift auf dieselbe Datenbank zu.
 */
// Codeception verlangt die Hook-Namen mit Unterstrich.
// phpcs:disable PSR2.Methods.MethodDeclaration.Underscore
final class AcceptanceDatenbank extends Module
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
        foreach (['APP_ENV' => 'test', 'TEST_TOKEN' => $token] as $name => $wert) {
            $_SERVER[$name] = $_ENV[$name] = $wert;
            putenv($name . '=' . $wert);
        }

        (new Dotenv())->bootEnv(dirname(__DIR__, 3) . '/.env');

        $kernel = new Kernel('test', (bool) $_SERVER['APP_DEBUG']);
        $kernel->boot();
        $this->kernel = $kernel;

        $this->pruefeDatenbank();
        $this->konsole('doctrine:database:create', ['--if-not-exists' => true]);
        $this->konsole('doctrine:migrations:migrate', ['--allow-no-migration' => true]);
    }

    public function _before(\Codeception\TestInterface $test): void
    {
        $verbindung = $this->verbindung();
        $schemaManager = $verbindung->createSchemaManager();
        $tabellen = [];
        foreach ($schemaManager->listTableNames() as $name) {
            if ('doctrine_migration_versions' !== $name) {
                $tabellen[] = $verbindung->quoteSingleIdentifier($name);
            }
        }

        if ([] !== $tabellen) {
            $verbindung->executeStatement('TRUNCATE ' . implode(', ', $tabellen) . ' RESTART IDENTITY CASCADE');
        }

        $this->entityManager()->clear();
    }

    public function _afterSuite(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
    }

    private function pruefeDatenbank(): void
    {
        $token = (string) $this->_getConfig('test_token');
        $name = $this->verbindung()->getParams()['dbname'] ?? '';
        $name = is_string($name) ? $name : '?';
        $sicher = 'test' === $this->kernel?->getEnvironment()
            && '' !== $token
            && str_ends_with($name, '_test' . $token);
        if (!$sicher) {
            throw new ModuleConfigException(self::class, 'Unsichere Datenbank für Akzeptanztests: ' . $name);
        }
    }

    /**
     * @param array<string, mixed> $optionen
     */
    private function konsole(string $befehl, array $optionen): void
    {
        $kernel = $this->kernel ?? throw new \LogicException('Kernel nicht gebootet.');
        $anwendung = new Application($kernel);
        $anwendung->setAutoExit(false);
        $ausgabe = new BufferedOutput();
        $eingabe = new ArrayInput(['command' => $befehl, '--no-interaction' => true] + $optionen);
        $code = $anwendung->run($eingabe, $ausgabe);
        if (0 !== $code) {
            throw new \RuntimeException($befehl . ' fehlgeschlagen: ' . $ausgabe->fetch());
        }
    }

    private function verbindung(): Connection
    {
        $verbindung = $this->kernel?->getContainer()->get('doctrine.dbal.default_connection');
        \assert($verbindung instanceof Connection);

        return $verbindung;
    }

    private function entityManager(): EntityManagerInterface
    {
        $em = $this->kernel?->getContainer()->get('doctrine.orm.entity_manager');
        \assert($em instanceof EntityManagerInterface);

        return $em;
    }
}
