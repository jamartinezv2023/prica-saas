<?php

declare(strict_types=1);

namespace App\Tests\Integration\Teacher;

use App\Tests\Support\Database\DatabaseIntegrationTestCase;

final class PedagogicalFunctionalHttpTest extends DatabaseIntegrationTestCase
{
    public function testIndividualAndCollectivePedagogicalWorkflow(): void
    {
        $context = $this->migratedDatabaseContext('prica_pedagogical_b603');
        $result = $context->executor()->run(
            ['php', 'tests/Integration/Teacher/pedagogical-functional-http-probe.php'],
            $context->symfonyEnvironment()->variables()
        );
        self::assertTrue($result->succeeded(), $result->combinedOutput());
        $payload = json_decode(trim($result->standardOutput()), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        foreach ([
            'ROLE_GUARD', 'INDIVIDUAL_CONTEXT', 'INDIVIDUAL_INVALID_BLOCKED', 'CHAIN_PERSISTED',
            'CHAIN_CONTEXT_BLOCKED', 'COLLECTIVE_CONTEXT', 'INVALID_BATCH_ATOMIC',
            'COLLECTIVE_PERSISTED', 'REVOKED_ASSIGNMENT_BLOCKED', 'SYNTHETIC_DATA_ONLY',
            'R6_HISTORY_ISOLATION', 'R6_HISTORY_REVOCATION',
            'EPHEMERAL_DATABASE_CONFIRMED',
        ] as $gate) {
            self::assertTrue($payload[$gate] ?? false, 'B603 gate failed: ' . $gate);
        }
    }
}
