<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Sync;

use App\Tests\Support\Database\CommandRunner;
use App\Tests\Support\Database\DatabaseIntegrationTestCase;

final class SyncJournalPersistenceTest extends
    DatabaseIntegrationTestCase
{
    public function testPersistsReloadsAndValidatesIdempotency(): void
    {
        $context = $this->migratedDatabaseContext(
            'prica_sync_journal'
        );

        $runner = new CommandRunner();

        $result = $runner->run(
            [
                'php',
                'tests/Integration/Infrastructure/Sync/'
                    . 'sync-journal-persistence-probe.php',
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
            'SYNC_JOURNAL_PERSISTENCE_OK',
            $result->standardOutput()
        );
    }
}
