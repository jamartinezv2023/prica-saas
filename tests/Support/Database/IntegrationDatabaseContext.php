<?php

declare(strict_types=1);

namespace App\Tests\Support\Database;

use PDO;

final class IntegrationDatabaseContext
{
    private function __construct(
        private readonly TestDatabaseCredentials $credentials,
        private readonly MariaDBTestEnvironment $databaseEnvironment,
        private readonly SymfonyTestEnvironment $symfonyEnvironment,
        private readonly SymfonyCommandRunner $symfony
    ) {}

    public static function start(
        string $prefix = 'prica_integration'
    ): self {
        $databaseEnvironment = MariaDBTestEnvironment::start($prefix);

        try {
            $credentials = TestDatabaseCredentials::fromConnection($databaseEnvironment->connection());
            $symfonyEnvironment = new SymfonyTestEnvironment(
                $databaseEnvironment->connection()
            );

            $symfony = new SymfonyCommandRunner(
                new CommandRunner(),
                $symfonyEnvironment,
                $databaseEnvironment,
                $databaseEnvironment->connection()
            );

            return new self(
                $credentials,
                $databaseEnvironment,
                $symfonyEnvironment,
                $symfony
            );
        } catch (\Throwable $throwable) {
            $databaseEnvironment->stop();

            throw $throwable;
        }
    }

    public function credentials(): TestDatabaseCredentials
    {
        return $this->credentials;
    }

    public function connection(): MariaDBConnection
    {
        return $this->databaseEnvironment->connection();
    }

    public function pdo(): PDO
    {
        return $this->databaseEnvironment->pdo();
    }

    public function symfonyEnvironment(): SymfonyTestEnvironment
    {
        return $this->symfonyEnvironment;
    }

    public function symfony(): SymfonyCommandRunner
    {
        return $this->symfony;
    }

    public function executor(): GuardedIntegrationProcessExecutor
    {
        return new GuardedIntegrationProcessExecutor(
            new CommandRunner(),
            $this->databaseEnvironment,
            $this->connection()
        );
    }

    public function migrate(): void
    {
        $result = $this->symfony->migrate();

        if (!$result->succeeded()) {
            throw new \RuntimeException(
                sprintf(
                    "Las migraciones fallaron.%s%s",
                    PHP_EOL,
                    $result->combinedOutput()
                )
            );
        }
    }

    public function stop(): void
    {
        $this->databaseEnvironment->stop();
    }
}
