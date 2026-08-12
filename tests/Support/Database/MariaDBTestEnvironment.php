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
    private const PORT_MAPPING_TIMEOUT_SECONDS = 30.0;

    private const PORT_MAPPING_RETRY_MICROSECONDS = 100_000;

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
                self::firstMappedPortWithRetry(
                    $container
                ),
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

    private static function firstMappedPortWithRetry(
        StartedGenericContainer $container
    ): int {
        $deadline = microtime(true)
            + self::PORT_MAPPING_TIMEOUT_SECONDS;

        $lastException = null;

        do {
            try {
                $port = $container->getFirstMappedPort();

                if ($port > 0) {
                    return $port;
                }
            } catch (\RuntimeException $exception) {
                $lastException = $exception;
            }

            usleep(
                self::PORT_MAPPING_RETRY_MICROSECONDS
            );
        } while (microtime(true) < $deadline);

        throw new \RuntimeException(
            sprintf(
                'Docker no publicó un puerto para MariaDB '
                . 'después de %.0f segundos.',
                self::PORT_MAPPING_TIMEOUT_SECONDS
            ),
            0,
            $lastException
        );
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
                'MariaDB no estuvo disponible en %s:%d '
                . 'después de 120 segundos.',
                $connection->host(),
                $connection->port()
            ),
            0,
            $lastException
        );
    }
}
