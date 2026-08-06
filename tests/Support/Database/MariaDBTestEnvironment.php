<?php

declare(strict_types=1);

namespace App\Tests\Support\Database;

use PDO;
use PDOStatement;
use Testcontainers\Container\StartedGenericContainer;
use Testcontainers\Modules\MariaDBContainer;
use Testcontainers\Wait\WaitForHostPort;

final class MariaDBTestEnvironment
{
    private function __construct(
        private readonly StartedGenericContainer $container,
        private readonly MariaDBConnection $connection,
        private readonly PDO $pdo
    ) {}

    public static function start(
        string $database,
        string $username,
        string $password
    ): self {
        $container = (new MariaDBContainer(
            '10.11'
        ))
            ->withMariaDBDatabase($database)
            ->withMariaDBUser(
                $username,
                $password
            )
            ->withWait(
                new WaitForHostPort()
            )
            ->start();

        try {
            $connection = new MariaDBConnection(
                $container->getHost(),
                $container->getFirstMappedPort(),
                $database,
                $username,
                $password
            );

            $pdo = self::connectWithRetry(
                $connection
            );

            return new self(
                $container,
                $connection,
                $pdo
            );
        } catch (\Throwable $throwable) {
            $container->stop();

            throw $throwable;
        }
    }

    public function connection(): MariaDBConnection
    {
        return $this->connection;
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function stop(): void
    {
        $this->container->stop();
    }

    private static function connectWithRetry(
        MariaDBConnection $connection
    ): PDO {
        $deadline = microtime(true) + 120.0;
        $lastException = null;

        do {
            try {
                $pdo = new PDO(
                    $connection->pdoDsn(),
                    $connection->username(),
                    $connection->password(),
                    [
                        PDO::ATTR_ERRMODE
                            => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE
                            => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES
                            => false,
                        PDO::ATTR_TIMEOUT
                            => 5,
                    ]
                );

                $statement = $pdo->query(
                    'SELECT 1'
                );

                if ($statement instanceof PDOStatement) {
                    return $pdo;
                }
            } catch (\PDOException $exception) {
                $lastException = $exception;
            }

            usleep(500_000);
        } while (microtime(true) < $deadline);

        throw new \RuntimeException(
            sprintf(
                'MariaDB no estuvo disponible en %s:%d después de 120 segundos.',
                $connection->host(),
                $connection->port()
            ),
            0,
            $lastException
        );
    }
}
