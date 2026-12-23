<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Runs against a real PostgreSQL test database (DATABASE_URL + "_test"): migrated once per run, emptied before
 * every test, then filled with the same demo data the Docker container loads.
 */
abstract class DatabaseTestCase extends WebTestCase
{
    private static bool $migrated = false;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $application = new Application(static::$kernel ?? throw new \LogicException('kernel not booted'));
        $application->setAutoExit(false);

        if (! self::$migrated) {
            $this->console($application, [
                'command' => 'doctrine:database:create',
                '--if-not-exists' => true,
            ]);
            $this->console($application, [
                'command' => 'doctrine:migrations:migrate',
                '--no-interaction' => true,
            ]);
            self::$migrated = true;
        }

        $connection = static::getContainer()->get(Connection::class);
        $connection->executeStatement('TRUNCATE shipment, driver, vehicle');
        $connection->executeStatement('ALTER SEQUENCE shipment_reference_seq RESTART WITH 1');
        $this->console($application, [
            'command' => 'app:seed-demo',
        ]);
    }

    /**
     * @param array<string, bool|string> $input
     */
    private function console(Application $application, array $input): void
    {
        $output = new BufferedOutput();
        $code = $application->run(new ArrayInput($input), $output);
        if ($code !== 0) {
            throw new \RuntimeException(\sprintf('%s failed: %s', $input['command'], $output->fetch()));
        }
    }
}
