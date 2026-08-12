<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Sync;

use App\Tests\Support\Database\CommandRunner;
use App\Tests\Support\Database\DatabaseIntegrationTestCase;

final class AtomicSyncRollbackTest extends
    DatabaseIntegrationTestCase
{
    public function testRollsBackDomainMutationWhenJournalFails(): void
    {
        $context = $this->migratedDatabaseContext(
            'prica_sync_rollback'
        );

        $runner = new CommandRunner();

        $result = $runner->run(
            [
                'php',
                'tests/Integration/Infrastructure/Sync/'
                    . 'atomic-sync-rollback-probe.php',
            ],
            $context
                ->symfonyEnvironment()
                ->variables()
        );

        self::assertTrue(
            $result->succeeded(),
            $result->combinedOutput()
        );

        self::assertStringContainsString(
            'ATOMIC_SYNC_ROLLBACK_OK',
            $result->standardOutput()
        );
    }
}
