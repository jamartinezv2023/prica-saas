<?php

declare(strict_types=1);

namespace App\Tests\Integration\Teacher;

use App\Tests\Support\Database\DatabaseIntegrationTestCase;

final class ExperienceFunctionalHttpTest extends DatabaseIntegrationTestCase
{
    public function testSignificantExperienceLifecycle(): void
    {
        $context = $this->migratedDatabaseContext('prica_experience_b606');
        $result = $context->executor()->run(
            ['php','tests/Integration/Teacher/experience-functional-http-probe.php'],
            $context->symfonyEnvironment()->variables()
        );
        self::assertTrue($result->succeeded(), $result->combinedOutput());
        $payload = json_decode(trim($result->standardOutput()), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        foreach ([
            'ROLE_GUARD','CONTEXT_AND_LEGACY_READ','INVALID_CONTEXT_ATOMIC','EXPERIENCE_AND_PARTICIPANTS_PERSISTED',
            'RICH_TEXT_PERSISTENCE_AND_ESCAPE','SUPPORT_UPLOAD_DOWNLOAD_AND_REMOVAL','SUPPORT_CLOSURE_IMMUTABLE','SUPPORT_CONTEXT_ISOLATED',
            'OFFLINE_HANDSHAKE_CREATE_RETRY','OFFLINE_CONFLICT_AND_UPDATE_RETRY','OFFLINE_ATTACHMENT_RECEIPT_ATOMICITY','OFFLINE_SESSION_ISOLATION',
            'TRANSITIONS_AND_CONCURRENCY','CLOSED_WITH_HISTORY','LEGACY_RECORD_UPGRADED','INDIVIDUAL_GROUP_SCOPE','FOREIGN_ACCESS_BLOCKED','REVOKED_ASSIGNMENT_BLOCKED',
        ] as $gate) {
            self::assertTrue($payload[$gate] ?? false, 'B606 gate failed: ' . $gate);
        }
    }
}
