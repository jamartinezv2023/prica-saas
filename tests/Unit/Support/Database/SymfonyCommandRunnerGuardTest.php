<?php

declare(strict_types=1);

namespace App\Tests\Unit\Support\Database;

use App\Tests\Support\Database\CommandRunner;
use App\Tests\Support\Database\MariaDBConnection;
use App\Tests\Support\Database\MariaDBTestEnvironment;
use App\Tests\Support\Database\SymfonyCommandRunner;
use App\Tests\Support\Database\SymfonyTestEnvironment;
use PDO;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

final class SymfonyCommandRunnerGuardTest extends TestCase
{
    private function connection(): MariaDBConnection
    {
        return new MariaDBConnection(
            '127.0.0.1',
            3306,
            'prica_guard_test',
            'guard_user',
            'synthetic_password'
        );
    }

    private function owner(
        MariaDBConnection $connection,
        bool $revoked = false
    ): MariaDBTestEnvironment {
        $reflection = new ReflectionClass(
            MariaDBTestEnvironment::class
        );

        $owner = $reflection->newInstanceWithoutConstructor();

        foreach ([
            'connection' => $connection,
            'pdo' => (new ReflectionClass(PDO::class))
                ->newInstanceWithoutConstructor(),
            'authorizationRevoked' => $revoked,
        ] as $name => $value) {
            (new ReflectionProperty(
                MariaDBTestEnvironment::class,
                $name
            ))->setValue($owner, $value);
        }

        return $owner;
    }

    private function assertCommandBlocked(
        SymfonyCommandRunner $runner
    ): void {
        $sentinel = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'prica_guard_'
            . bin2hex(random_bytes(12));

        self::assertFileDoesNotExist($sentinel);

        try {
            try {
                $runner->console([
                    '-r',
                    'file_put_contents('
                    . var_export($sentinel, true)
                    . ', "UNEXPECTED_EXECUTION");',
                ]);

                self::fail(
                    'El ejecutor no rechazó el comando.'
                );
            } catch (\RuntimeException $exception) {
                self::assertNotSame('', $exception->getMessage());
            }

            self::assertFileDoesNotExist($sentinel);
        } finally {
            if (is_file($sentinel)) {
                unlink($sentinel);

                self::fail(
                    'Se detectó un efecto de ejecución inesperado.'
                );
            }
        }
    }

    public function testRejectsMissingOwner(): void
    {
        $connection = $this->connection();

        $runner = new SymfonyCommandRunner(
            new CommandRunner(),
            new SymfonyTestEnvironment($connection)
        );

        $this->assertCommandBlocked($runner);
    }

    public function testRejectsDifferentConnection(): void
    {
        $connection = $this->connection();

        $runner = new SymfonyCommandRunner(
            new CommandRunner(),
            new SymfonyTestEnvironment($connection),
            $this->owner($connection),
            $this->connection()
        );

        $this->assertCommandBlocked($runner);
    }

    public function testRejectsRevokedOwner(): void
    {
        $connection = $this->connection();

        $runner = new SymfonyCommandRunner(
            new CommandRunner(),
            new SymfonyTestEnvironment($connection),
            $this->owner($connection, true),
            $connection
        );

        $this->assertCommandBlocked($runner);
    }

    public function testRejectsFabricatedMatchingOwnerAndConnection(): void
    {
        $connection = $this->connection();

        $runner = new SymfonyCommandRunner(
            new CommandRunner(),
            new SymfonyTestEnvironment($connection),
            $this->owner($connection),
            $connection
        );

        $this->assertCommandBlocked($runner);
    }
}
