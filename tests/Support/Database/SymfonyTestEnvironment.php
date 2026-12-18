<?php

declare(strict_types=1);

namespace App\Tests\Support\Database;

final readonly class SymfonyTestEnvironment
{
    public function __construct(
        private MariaDBConnection $connection,
        private string $applicationEnvironment = 'test',
        private bool $debug = false
    ) {
        if ('' === trim($this->applicationEnvironment)) {
            throw new \InvalidArgumentException(
                'APP_ENV no puede estar vacío.'
            );
        }
    }

    /**
     * @return array<string, string>
     */
    public function variables(): array
    {
        return [
            'APP_ENV' => $this->applicationEnvironment,
            'APP_DEBUG' => $this->debug
                ? '1'
                : '0',
            'APP_SECRET' => 'prica-integration-test-secret',
            'DATABASE_URL' => $this->connection->databaseUrl(),
            'DEFAULT_URI' => 'http://localhost',
            'KERNEL_CLASS' => 'App\\Kernel',
            'MAILER_DSN' => 'null://null',
            'TRUSTED_HOSTS' => '^(localhost|127\.0\.0\.1|host\.docker\.internal)$',
            'TRUSTED_PROXIES' => '127.0.0.1,REMOTE_ADDR',
        ];
    }

    public function connection(): MariaDBConnection
    {
        return $this->connection;
    }
}
