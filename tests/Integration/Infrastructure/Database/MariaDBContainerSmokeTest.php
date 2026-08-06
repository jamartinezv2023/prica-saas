<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Database;

use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use Testcontainers\Modules\MariaDBContainer;

final class MariaDBContainerSmokeTest extends TestCase
{
    public function testStartsConnectsAndPersistsTemporaryData(): void
    {
        $database = 'prica_test';
        $username = 'prica_test';
        $password = 'prica_test_password';

        /*
         * MariaDBContainer espera únicamente la versión.
         * Internamente construye la imagen "mariadb:<version>".
         */
        $container = (new MariaDBContainer(
            '10.11'
        ))
            ->withMariaDBDatabase($database)
            ->withMariaDBUser(
                $username,
                $password
            )
            ->start();

        try {
            $host = $container->getHost();
            $port = $container->getFirstMappedPort();

            self::assertNotSame('', $host);
            self::assertGreaterThan(0, $port);

            $pdo = new PDO(
                sprintf(
                    'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                    $host,
                    $port,
                    $database
                ),
                $username,
                $password,
                [
                    PDO::ATTR_ERRMODE
                        => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE
                        => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES
                        => false,
                ]
            );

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
                'message' => 'PRICA Testcontainers operativo',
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
                'PRICA Testcontainers operativo',
                $message
            );
        } finally {
            $container->stop();
        }
    }
}
