<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Sync;

use App\Tests\Support\Database\CommandRunner;
use App\Tests\Support\Database\DatabaseIntegrationTestCase;

final class MultiOperationEnvelopeIntegrationTest extends
    DatabaseIntegrationTestCase
{
    public function testProcessesMixedMultiOperationEnvelopeAgainstMariaDb(): void
    {
        $context = $this->migratedDatabaseContext(
            'prica_sync_multi_envelope'
        );

        $runner = new CommandRunner();

        $result = $runner->run(
            [
                'php',
                'tests/Integration/Infrastructure/Sync/'
                    . 'multi-operation-envelope-integration-probe.php',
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
            'MULTI_OPERATION_ENVELOPE_INTEGRATION_OK',
            $result->standardOutput()
        );
    }
}
