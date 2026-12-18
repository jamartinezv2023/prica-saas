<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Database;

use App\Tests\Support\Database\EffectiveDatabaseGuard;
use App\Tests\Support\Database\IntegrationDatabaseContext;
use App\Tests\Support\Database\IsolatedDatabaseLease;
use Doctrine\DBAL\DriverManager;
use PDOStatement;
use PHPUnit\Framework\TestCase;

final class MariaDBContainerSmokeTest extends TestCase
{
    public function testStartsConnectsAndPersistsTemporaryData(): void
    {
        $context = IntegrationDatabaseContext::start('prica_smoke');
        try {
            $pdo = $context->pdo();
            self::assertNotSame('', $context->connection()->host());
            self::assertGreaterThan(0, $context->connection()->port());

            $versionStatement = $pdo->query(
                'SELECT VERSION()'
            );

            self::assertInstanceOf(
                PDOStatement::class,
                $versionStatement
            );

            $version = $versionStatement->fetchColumn();

            self::assertIsString($version);
            self::assertStringContainsString(
                'MariaDB',
                $version
            );

            $pdo->exec(
                <<<'SQL'
                    CREATE TABLE integration_probe (
                        id INT UNSIGNED AUTO_INCREMENT NOT NULL,
                        message VARCHAR(100) NOT NULL,
                        PRIMARY KEY (id)
                    ) ENGINE=InnoDB
                    DEFAULT CHARACTER SET utf8mb4
                    COLLATE `utf8mb4_unicode_ci`
                    SQL
            );

            $insertStatement = $pdo->prepare(
                <<<'SQL'
                    INSERT INTO integration_probe (message)
                    VALUES (:message)
                    SQL
            );

            self::assertInstanceOf(
                PDOStatement::class,
                $insertStatement
            );

            $inserted = $insertStatement->execute([
                'message' => 'PRICA MariaDB aislada operativa',
            ]);

            self::assertTrue($inserted);

            $messageStatement = $pdo->query(
                <<<'SQL'
                    SELECT message
                    FROM integration_probe
                    WHERE id = 1
                    SQL
            );

            self::assertInstanceOf(
                PDOStatement::class,
                $messageStatement
            );

            $message = $messageStatement->fetchColumn();

            self::assertSame(
                'PRICA MariaDB aislada operativa',
                $message
            );
            // Positive lease and fail-closed dispatch are tested on a real server.
            $environment = $context->symfonyEnvironment()->variables();
            $this->assertRejected(fn() => $context->executor()->run(
                ['php', '--version'],
                $environment
            ));
            $wrong = $environment;
            $wrong['DATABASE_URL'] = 'mysql://invalid:invalid@127.0.0.1:3306/not_a_lab';
            $this->assertRejected(fn() => $context->executor()->run(
                ['php', 'bin/console', 'doctrine:migrations:status', '--env=test'],
                $wrong
            ));
            foreach (IsolatedDatabaseLease::all() as $lease) {
                if ($lease->connection->database() !== $context->connection()->database()) {
                    continue;
                }
                $wrongConnection = DriverManager::getConnection([
                    'driver' => 'pdo_mysql', 'host' => '127.0.0.1', 'port' => 1,
                    'dbname' => 'not_a_lab', 'user' => 'invalid', 'password' => 'invalid',
                ]);
                $this->assertRejected(static function () use ($wrongConnection, $lease): void {
                    EffectiveDatabaseGuard::assertConnection($wrongConnection, $lease);
                });
                self::assertFalse($wrongConnection->isConnected());
            }
            $runner = $context->executor();
        } finally {
            $context->stop();
        }
        $this->assertRejected(fn() => $runner->run(
            ['php', 'bin/console', 'doctrine:migrations:status', '--env=test'],
            $environment
        ));
    }

    private function assertRejected(callable $action): void
    {
        try {
            $action();
            self::fail('Expected authorization rejection.');
        } catch (\RuntimeException $exception) {
            self::assertSame(
                'Integration database destination is not verified.',
                $exception->getMessage()
            );
        }
    }
}
