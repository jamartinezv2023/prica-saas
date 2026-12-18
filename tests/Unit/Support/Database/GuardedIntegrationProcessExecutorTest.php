<?php

declare(strict_types=1);

namespace App\Tests\Unit\Support\Database;

use App\Tests\Support\Database\GuardedIntegrationProcessExecutor;
use App\Tests\Support\Database\ProcessExecutor;
use App\Tests\Support\Database\ProcessResult;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class GuardedIntegrationProcessExecutorTest extends TestCase
{
    public function testRejectsProcessWithoutExecutingDelegate(): void
    {
        $spy = new class implements ProcessExecutor {
            public int $calls = 0;

            public function run(
                array $command,
                array $environment = []
            ): ProcessResult {
                $this->calls++;

                throw new RuntimeException(
                    'UNEXPECTED_DELEGATE_EXECUTION'
                );
            }
        };

        $executor = new GuardedIntegrationProcessExecutor($spy);

        try {
            $executor->run(['php', '--version']);

            self::fail('Expected rejection was not thrown.');
        } catch (RuntimeException $exception) {
            self::assertSame(0, $spy->calls);

            self::assertStringNotContainsString(
                'UNEXPECTED_DELEGATE_EXECUTION',
                $exception->getMessage()
            );
        }
    }

    public function testRejectsEvenWithExplicitEnvironment(): void
    {
        $spy = new class implements ProcessExecutor {
            public int $calls = 0;

            public function run(
                array $command,
                array $environment = []
            ): ProcessResult {
                $this->calls++;

                throw new RuntimeException(
                    'UNEXPECTED_DELEGATE_EXECUTION'
                );
            }
        };

        $executor = new GuardedIntegrationProcessExecutor($spy);

        try {
            $executor->run(
                ['php', '--version'],
                ['APP_ENV' => 'test']
            );

            self::fail('Expected rejection was not thrown.');
        } catch (RuntimeException $exception) {
            self::assertSame(0, $spy->calls);

            self::assertStringNotContainsString(
                'UNEXPECTED_DELEGATE_EXECUTION',
                $exception->getMessage()
            );
        }
    }
}
