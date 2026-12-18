<?php

declare(strict_types=1);

namespace App\Tests\Integration\Teacher;

use App\Tests\Support\Database\DatabaseIntegrationTestCase;

final class ImprovementFunctionalHttpTest extends DatabaseIntegrationTestCase
{
    public function testImprovementPlanLifecycle(): void
    {
        $context = $this->migratedDatabaseContext('prica_improvement_b604');
        $result = $context->executor()->run(
            ['php','tests/Integration/Teacher/improvement-functional-http-probe.php'],
            $context->symfonyEnvironment()->variables()
        );
        self::assertTrue($result->succeeded(), $result->combinedOutput());
        $payload = json_decode(trim($result->standardOutput()), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        foreach ([
            'ROLE_GUARD','CONTEXT_AND_LEGACY_READ','INVALID_CONTEXT_ATOMIC','PLAN_AND_PARTICIPANTS_PERSISTED',
            'TRANSITIONS_AND_CONCURRENCY','CLOSED_WITH_HISTORY','INDIVIDUAL_GROUP_SCOPE','FOREIGN_ACCESS_BLOCKED','REVOKED_ASSIGNMENT_BLOCKED',
        ] as $gate) {
            self::assertTrue($payload[$gate] ?? false, 'B604 gate failed: ' . $gate);
        }
    }
}
