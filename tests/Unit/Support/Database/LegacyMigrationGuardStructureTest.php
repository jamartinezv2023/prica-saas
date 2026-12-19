<?php

declare(strict_types=1);

namespace App\Tests\Unit\Support\Database;

use PHPUnit\Framework\TestCase;

final class LegacyMigrationGuardStructureTest extends TestCase
{
    public function testMigrationUsesOnlyGuardedContext(): void
    {
        $path = dirname(__DIR__, 3)
            . '/Integration/Infrastructure/Migrations/MigrationsFromZeroTest.php';
        $source = file_get_contents($path);
        self::assertIsString($source);
        self::assertStringContainsString("IntegrationDatabaseContext::start('prica_migrations')", $source);
        self::assertStringContainsString('$context->migrate()', $source);
        self::assertStringContainsString('$context->executor()->run(', $source);
        self::assertStringNotContainsString('new CommandRunner', $source);
        self::assertStringNotContainsString('MariaDBTestEnvironment::start(', $source);
    }

    public function testGuardRemainsUnconditionallyRejecting(): void
    {
        $path = dirname(__DIR__, 3)
            . '/Support/Database/IntegrationDatabaseGuard.php';

        self::assertFileExists($path);

        $source = file_get_contents($path);

        self::assertIsString($source);

        self::assertStringContainsString(
            'public static function rejectUnverifiedDestination(): never',
            $source
        );

        self::assertStringContainsString(
            'throw new \RuntimeException(',
            $source
        );
    }
}
