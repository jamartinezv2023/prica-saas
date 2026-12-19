<?php

declare(strict_types=1);

namespace App\Tests\Unit\Support\Database;

use App\Tests\Support\Database\IntegrationDatabaseContext;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class LegacyMigrationGuardBehaviorTest extends TestCase
{
    public function testMigrationContextRejectsOutsideOrchestrator(): void
    {
        $old = getenv('PRICA_QA_RUN_ID');
        putenv('PRICA_QA_RUN_ID');
        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Integration database destination is not verified.');
            IntegrationDatabaseContext::start('prica_migrations');
        } finally {
            putenv(is_string($old) ? 'PRICA_QA_RUN_ID=' . $old : 'PRICA_QA_RUN_ID');
        }
    }
}
