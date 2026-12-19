<?php

declare(strict_types=1);

namespace App\Tests\Integration\Teacher;

use App\Tests\Support\Database\DatabaseIntegrationTestCase;

final class AreaFunctionalHttpTest extends DatabaseIntegrationTestCase
{
    public function testAreaRevisionAndLessonDraftWorkflow(): void
    {
        $context = $this->migratedDatabaseContext('prica_area_b602');
        $result = $context->executor()->run(
            ['php', 'tests/Integration/Teacher/area-functional-http-probe.php'],
            $context->symfonyEnvironment()->variables()
        );
        self::assertTrue($result->succeeded(), $result->combinedOutput());
        $payload = json_decode(trim($result->standardOutput()), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        foreach ([
            'ROLE_GUARD', 'CONTEXT_FILTERED', 'CSRF_BLOCKED', 'INVALID_CONTEXT_BLOCKED',
            'FIRST_REVISION_PERSISTED', 'STALE_REVISION_BLOCKED', 'REVISION_HISTORY_PERSISTED',
            'INCOMPATIBLE_REUSE_BLOCKED', 'DRAFT_PERSISTED_WITH_ORIGIN', 'REVOKED_SOURCE_READ_ONLY',
            'CROSS_TENANT_DRAFT_BLOCKED', 'EPHEMERAL_DATABASE_CONFIRMED', 'SYNTHETIC_DATA_ONLY',
        ] as $gate) {
            self::assertTrue($payload[$gate] ?? false, 'B602 gate failed: ' . $gate);
        }
    }
}
