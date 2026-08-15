<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Sync;

use App\Tests\Support\Database\CommandRunner;
use App\Tests\Support\Database\DatabaseIntegrationTestCase;

final class PullSyncServiceIntegrationTest extends
    DatabaseIntegrationTestCase
{
    public function testPullsPaginatedTenantIsolatedServerChanges(): void
    {
        $context = $this->migratedDatabaseContext(
            'prica_pull_sync_service'
        );

        $runner = new CommandRunner();

        $result = $runner->run(
            [
                'php',
                'tests/Integration/Infrastructure/Sync/'
                    . 'pull-sync-service-probe.php',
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
            'PULL_SYNC_SERVICE_OK',
            $result->standardOutput()
        );
    }
}
