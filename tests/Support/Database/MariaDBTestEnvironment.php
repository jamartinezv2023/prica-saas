<?php

declare(strict_types=1);

namespace App\Tests\Support\Database;

use PDO;

final class MariaDBTestEnvironment
{
    /** @var array<string,true> */
    private static array $consumed = [];

    /** @var \WeakMap<self,true>|null */
    private static ?\WeakMap $issued = null;

    private bool $authorizationRevoked = false;

    private function __construct(
        private readonly IsolatedDatabaseLease $lease,
        private readonly MariaDBConnection $connection,
        private readonly PDO $pdo,
    ) {}

    public static function start(string $prefix = 'prica_integration'): self
    {
        foreach (IsolatedDatabaseLease::all() as $lease) {
            if ($lease->prefix !== $prefix || isset(self::$consumed[$lease->id])) {
                continue;
            }
            // A lease is single-use even if authentication or initialization fails.
            self::$consumed[$lease->id] = true;
            $connection = $lease->connection;
            $pdo = new PDO($connection->pdoDsn(), $connection->username(), $connection->password(), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 5,
            ]);
            $environment = new self($lease, $connection, $pdo);
            $environment->assertIdentity();
            $tables = $pdo->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()');
            if ($tables === false || (string) $tables->fetchColumn() !== '0') {
                IntegrationDatabaseGuard::rejectUnverifiedDestination();
            }
            self::$issued ??= new \WeakMap();
            self::$issued[$environment] = true;

            return $environment;
        }

        IntegrationDatabaseGuard::rejectUnverifiedDestination();
    }

    public function assertAuthorizedFor(MariaDBConnection $connection): void
    {
        if (self::$issued === null || !isset(self::$issued[$this])
            || $this->authorizationRevoked || $this->connection !== $connection) {
            IntegrationDatabaseGuard::rejectUnverifiedDestination();
        }
        $this->assertIdentity();
    }

    private function assertIdentity(): void
    {
        $statement = $this->pdo->query(IsolatedDatabaseLease::IDENTITY_SQL);
        if ($statement === false) {
            IntegrationDatabaseGuard::rejectUnverifiedDestination();
        }
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            IntegrationDatabaseGuard::rejectUnverifiedDestination();
        }
        $this->lease->assertServerIdentity($row);
    }

    public function connection(): MariaDBConnection
    {
        if (self::$issued === null || !isset(self::$issued[$this]) || $this->authorizationRevoked) {
            IntegrationDatabaseGuard::rejectUnverifiedDestination();
        }
        return $this->connection;
    }

    public function pdo(): PDO
    {
        $this->assertAuthorizedFor($this->connection());
        return $this->pdo;
    }

    public function leaseId(): string
    {
        $this->assertAuthorizedFor($this->connection());
        return $this->lease->id;
    }

    public function stop(): void
    {
        $this->authorizationRevoked = true;
        if (self::$issued !== null && isset(self::$issued[$this])) {
            unset(self::$issued[$this]);
        }
        // The host orchestrator removes the actual MariaDB container and its volume.
    }
}
