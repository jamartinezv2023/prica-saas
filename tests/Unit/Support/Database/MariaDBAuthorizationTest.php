<?php

declare(strict_types=1);

namespace App\Tests\Unit\Support\Database;

use App\Tests\Support\Database\MariaDBConnection;
use App\Tests\Support\Database\MariaDBTestEnvironment;
use PDO;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

final class MariaDBAuthorizationTest extends TestCase
{
    private function connection(): MariaDBConnection
    {
        return new MariaDBConnection(
            '127.0.0.1',
            3306,
            'prica_isolated_test',
            'test_user',
            'synthetic_password'
        );
    }

    private function environment(
        MariaDBConnection $connection,
        bool $revoked = false
    ): MariaDBTestEnvironment {
        $environment = (new ReflectionClass(
            MariaDBTestEnvironment::class
        ))->newInstanceWithoutConstructor();

        $pdo = (new ReflectionClass(PDO::class))
            ->newInstanceWithoutConstructor();

        foreach ([
            'connection' => $connection,
            'pdo' => $pdo,
            'authorizationRevoked' => $revoked,
        ] as $name => $value) {
            $property = new ReflectionProperty(
                MariaDBTestEnvironment::class,
                $name
            );

            $property->setValue($environment, $value);
        }

        return $environment;
    }

    public function testRejectsUninitializedEnvironment(): void
    {
        $environment = (new ReflectionClass(
            MariaDBTestEnvironment::class
        ))->newInstanceWithoutConstructor();

        $this->expectException(\RuntimeException::class);

        $environment->assertAuthorizedFor($this->connection());
    }

    public function testRejectsFabricatedIdenticalConnection(): void
    {
        $connection = $this->connection();
        $environment = $this->environment($connection);

        $this->expectException(\RuntimeException::class);
        $environment->assertAuthorizedFor($connection);
    }

    public function testRejectsDifferentConnection(): void
    {
        $connection = $this->connection();
        $environment = $this->environment($connection);

        $this->expectException(\RuntimeException::class);

        $environment->assertAuthorizedFor(
            $this->connection()
        );
    }

    public function testRejectsRevokedAuthorization(): void
    {
        $connection = $this->connection();
        $environment = $this->environment($connection, true);

        $this->expectException(\RuntimeException::class);

        $environment->assertAuthorizedFor($connection);
    }

    public function testRepeatedRevocationDoesNotRestoreAuthorization(): void
    {
        $connection = $this->connection();
        $environment = $this->environment($connection, true);

        $property = new ReflectionProperty(
            MariaDBTestEnvironment::class,
            'authorizationRevoked'
        );

        self::assertTrue($property->getValue($environment));

        $this->expectException(\RuntimeException::class);

        $environment->assertAuthorizedFor($connection);
    }
    public function testRejectsPartiallyInitializedEnvironment(): void
    {
        $connection = $this->connection();
        $environment = (new ReflectionClass(MariaDBTestEnvironment::class))
            ->newInstanceWithoutConstructor();
        (new ReflectionProperty(MariaDBTestEnvironment::class, 'connection'))
            ->setValue($environment, $connection);

        $this->expectException(\RuntimeException::class);
        $environment->assertAuthorizedFor($connection);
    }
}
