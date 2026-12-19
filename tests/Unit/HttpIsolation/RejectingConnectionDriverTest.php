<?php

declare(strict_types=1);

namespace App\Tests\Unit\HttpIsolation;

use App\Tests\Support\HttpIsolation\RejectingConnectionDriver;
use PHPUnit\Framework\TestCase;

final class RejectingConnectionDriverTest extends TestCase
{
    public function testConnectionAttemptIsRejected(): void
    {
        $driver = new RejectingConnectionDriver();

        self::assertSame(0, $driver->attemptCount());

        try {
            $driver->connect([]);
            self::fail('Database connection unexpectedly permitted.');
        } catch (\RuntimeException $exception) {
            self::assertSame(
                'PRICA HTTP isolation: database connection forbidden.',
                $exception->getMessage()
            );
        }

        self::assertSame(1, $driver->attemptCount());
    }

    public function testEveryConnectionAttemptIsRejected(): void
    {
        $driver = new RejectingConnectionDriver();

        for ($attempt = 1; $attempt <= 3; ++$attempt) {
            try {
                $driver->connect([]);
                self::fail('Database connection unexpectedly permitted.');
            } catch (\RuntimeException $exception) {
                self::assertSame(
                    'PRICA HTTP isolation: database connection forbidden.',
                    $exception->getMessage()
                );
            }

            self::assertSame($attempt, $driver->attemptCount());
        }
    }
}
