<?php

declare(strict_types=1);

namespace App\Tests\Unit\Support\Database;

use App\Tests\Support\Database\MariaDBConnection;
use App\Tests\Support\Database\MariaDBTestEnvironment;
use App\Tests\Support\Database\ProcessExecutor;
use App\Tests\Support\Database\ProcessResult;
use App\Tests\Support\Database\SymfonyCommandRunner;
use App\Tests\Support\Database\SymfonyTestEnvironment;
use PDO;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

final class SymfonyCommandRunnerProcessSpy implements ProcessExecutor
{
    public int $invocations = 0;

    public function run(
        array $command,
        array $environment = []
    ): ProcessResult {
        ++$this->invocations;

        throw new \LogicException(
            'UNEXPECTED_PROCESS_EXECUTION'
        );
    }
}

final class SymfonyCommandRunnerProcessSpyTest extends TestCase
{
    private function connection(): MariaDBConnection
    {
        return new MariaDBConnection(
            '127.0.0.1',
            3306,
            'prica_spy_test',
            'spy_user',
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

    private function assertBlockedWithoutProcess(
        SymfonyCommandRunner $runner,
        SymfonyCommandRunnerProcessSpy $spy
    ): void {
        try {
            $runner->console(['about']);

            self::fail('El comando no fue bloqueado.');
        } catch (\RuntimeException $exception) {
            self::assertNotSame(
                '',
                $exception->getMessage()
            );
        } finally {
            self::assertSame(
                0,
                $spy->invocations,
                'RUN_INVOCATION_COUNT debe ser cero.'
            );
        }
    }

    public function testMissingAuthorizationNeverInvokesProcess(): void
    {
        $connection = $this->connection();
        $spy = new SymfonyCommandRunnerProcessSpy();

        $runner = new SymfonyCommandRunner(
            $spy,
            new SymfonyTestEnvironment($connection)
        );

        $this->assertBlockedWithoutProcess($runner, $spy);
    }

    public function testDifferentOwnerConnectionNeverInvokesProcess(): void
    {
        $connection = $this->connection();
        $spy = new SymfonyCommandRunnerProcessSpy();

        $runner = new SymfonyCommandRunner(
            $spy,
            new SymfonyTestEnvironment($connection),
            $this->owner($connection),
            $this->connection()
        );

        $this->assertBlockedWithoutProcess($runner, $spy);
    }

    public function testRevokedAuthorizationNeverInvokesProcess(): void
    {
        $connection = $this->connection();
        $spy = new SymfonyCommandRunnerProcessSpy();

        $runner = new SymfonyCommandRunner(
            $spy,
            new SymfonyTestEnvironment($connection),
            $this->owner($connection, true),
            $connection
        );

        $this->assertBlockedWithoutProcess($runner, $spy);
    }

    public function testReflectedOwnerStillBlocked(): void
    {
        $connection = $this->connection();
        $spy = new SymfonyCommandRunnerProcessSpy();

        $runner = new SymfonyCommandRunner(
            $spy,
            new SymfonyTestEnvironment($connection),
            $this->owner($connection),
            $connection
        );

        $this->assertBlockedWithoutProcess($runner, $spy);
    }

    public function testSymfonyConnectionMismatchNeverInvokesProcess(): void
    {
        $authorized = $this->connection();
        $different = $this->connection();
        $spy = new SymfonyCommandRunnerProcessSpy();

        $runner = new SymfonyCommandRunner(
            $spy,
            new SymfonyTestEnvironment($different),
            $this->owner($authorized),
            $authorized
        );

        $this->assertBlockedWithoutProcess($runner, $spy);
    }
}
