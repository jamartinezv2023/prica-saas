<?php

declare(strict_types=1);

namespace App\Tests\Support\Database;

use App\Kernel;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;

final class EffectiveDatabaseGuard
{
    public static function assertKernel(Kernel $kernel): void
    {
        $lease = IsolatedDatabaseLease::selected();
        if ($kernel->getEnvironment() !== 'test' || $kernel->isDebug()) {
            IntegrationDatabaseGuard::rejectUnverifiedDestination();
        }
        $registry = $kernel->getContainer()->get('doctrine');
        if (!$registry instanceof ManagerRegistry) {
            IntegrationDatabaseGuard::rejectUnverifiedDestination();
        }
        $connection = $registry->getConnection();
        if (!$connection instanceof Connection) {
            IntegrationDatabaseGuard::rejectUnverifiedDestination();
        }
        self::assertConnection($connection, $lease);
    }

    public static function assertConnection(Connection $connection, IsolatedDatabaseLease $lease): void
    {
        $p = $connection->getParams();
        $c = $lease->connection;
        $expected = [
            'driver' => 'pdo_mysql', 'host' => $c->host(), 'port' => (string) $c->port(),
            'database' => $c->database(), 'username' => $c->username(),
        ];
        $actual = [
            'driver' => $p['driver'] ?? null, 'host' => $p['host'] ?? null,
            'port' => is_int($p['port'] ?? null) || is_string($p['port'] ?? null)
                ? (string) $p['port'] : null,
            'database' => $p['dbname'] ?? null, 'username' => $p['user'] ?? null,
        ];
        if (!(new SyntheticDestinationIdentityComparator())->matches($expected, $actual)
            || ($p['password'] ?? null) !== $c->password()
            || isset($p['unix_socket']) || isset($p['primary']) || isset($p['replica'])) {
            IntegrationDatabaseGuard::rejectUnverifiedDestination();
        }
        $row = $connection->fetchAssociative(IsolatedDatabaseLease::IDENTITY_SQL);
        if ($row === false) {
            IntegrationDatabaseGuard::rejectUnverifiedDestination();
        }
        $lease->assertServerIdentity($row);
    }
}
