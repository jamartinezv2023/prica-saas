<?php

declare(strict_types=1);

namespace App\Tests\Integration\Teacher;

use App\Tests\Support\Database\DatabaseIntegrationTestCase;

final class ProjectFunctionalHttpTest extends DatabaseIntegrationTestCase
{
    public function testTransversalProjectLifecycle(): void
    {
        $context = $this->migratedDatabaseContext('prica_project_b605');
        $result = $context->executor()->run(
            ['php','tests/Integration/Teacher/project-functional-http-probe.php'],
            $context->symfonyEnvironment()->variables()
        );
        self::assertTrue($result->succeeded(), $result->combinedOutput());
        $payload = json_decode(trim($result->standardOutput()), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        foreach ([
            'ROLE_GUARD','CONTEXT_AND_LEGACY_READ','INVALID_CONTEXT_ATOMIC','PROJECT_AND_PARTICIPANTS_PERSISTED',
            'TRANSITIONS_AND_CONCURRENCY','CLOSED_WITH_HISTORY','INDIVIDUAL_GROUP_SCOPE','FOREIGN_ACCESS_BLOCKED','REVOKED_ASSIGNMENT_BLOCKED',
        ] as $gate) {
            self::assertTrue($payload[$gate] ?? false, 'B605 gate failed: ' . $gate);
        }
    }
}
