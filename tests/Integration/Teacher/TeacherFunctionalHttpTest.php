<?php

declare(strict_types=1);

namespace App\Tests\Integration\Teacher;

use App\Tests\Support\Database\DatabaseIntegrationTestCase;

final class TeacherFunctionalHttpTest extends DatabaseIntegrationTestCase
{
    public function testTeacherProvisioningAndPedagogicalWorkflow(): void
    {
        $context = $this->migratedDatabaseContext('prica_teacher_b6');
        $result = $context->executor()->run(
            ['php', 'tests/Integration/Teacher/teacher-functional-http-probe.php'],
            $context->symfonyEnvironment()->variables()
        );

        self::assertTrue($result->succeeded(), $result->combinedOutput());
        $payload = json_decode(trim($result->standardOutput()), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        foreach ([
            'ANONYMOUS_BLOCKED', 'ADMIN_REAL_LOGIN', 'ASSIGNMENT_CREATED',
            'FOREIGN_ASSIGNMENT_REJECTED', 'ROLE_GRANTED', 'UNPRIVILEGED_BLOCKED',
            'PERSISTED_ASSIGNMENT_POLICY', 'PERSISTED_ACTIVE_ENROLLMENT',
            'TEACHER_REAL_LOGIN', 'CONTEXT_RENDERED', 'STUDENT_ISOLATION',
            'OWN_ASSIGNMENT_FILTER', 'OWN_STUDENT_DETAIL',
            'ASSIGNMENT_LIST_ISOLATION', 'ADMIN_ACTION_BLOCKED', 'CSRF_BLOCKED',
            'FOREIGN_CONTEXT_BLOCKED', 'PLAN_PERSISTED', 'WEEK_PERSISTED',
            'PLAN_ISOLATION', 'REVOKED_ASSIGNMENT_BLOCKED', 'HISTORY_PRESERVED',
            'EPHEMERAL_DATABASE_CONFIRMED', 'SYNTHETIC_DATA_ONLY',
        ] as $gate) {
            self::assertTrue($payload[$gate] ?? false, 'B6 gate failed: ' . $gate);
        }
    }
}
