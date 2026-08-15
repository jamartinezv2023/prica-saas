<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Sync;

use App\Tests\Support\Database\CommandRunner;
use App\Tests\Support\Database\DatabaseIntegrationTestCase;

final class DoctrineSyncChangeFeedTest extends
    DatabaseIntegrationTestCase
{
    public function testProvidesTenantIsolatedOrderedChangeFeed(): void
    {
        $context = $this->migratedDatabaseContext(
            'prica_sync_change_feed'
        );

        $runner = new CommandRunner();

        $result = $runner->run(
            [
                'php',
                'tests/Integration/Infrastructure/Sync/'
                    . 'doctrine-sync-change-feed-probe.php',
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
            'DOCTRINE_SYNC_CHANGE_FEED_OK',
            $result->standardOutput()
        );
    }
}
