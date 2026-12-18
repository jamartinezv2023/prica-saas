<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;

final class R1C_R5_R2_EvidenceCrudArchitectureTest extends TestCase
{
    public function testEvidenceCrudUsesDomainVersioningAndGuards(): void
    {
        $root = dirname(__DIR__, 2);

        $controller = file_get_contents(
            $root . '/src/Controller/EvidenceController.php'
        );

        $entity = file_get_contents(
            $root .
            '/src/Evidence/Infrastructure/Persistence/' .
            'Doctrine/Entity/Evidence.php'
        );

        self::assertIsString($controller);
        self::assertIsString($entity);

        self::assertStringContainsString(
            "name: 'app_evidence_edit'",
            $controller
        );

        self::assertStringContainsString(
            "name: 'app_evidence_update'",
            $controller
        );

        self::assertStringContainsString(
            "name: 'app_evidence_delete'",
            $controller
        );

        self::assertStringContainsString(
            '$evidence->updateContent(',
            $controller
        );

        self::assertStringContainsString(
            "'evidence_update_'",
            $controller
        );

        self::assertStringContainsString(
            "'evidence_delete_'",
            $controller
        );

        self::assertStringContainsString(
            "'EVIDENCE_UPDATED'",
            $controller
        );

        self::assertStringContainsString(
            "'EVIDENCE_DELETED'",
            $controller
        );

        self::assertGreaterThanOrEqual(
            4,
            substr_count(
                $controller,
                'evidenceForTenant('
            )
        );

        self::assertStringContainsString(
            'public function updateContent(',
            $entity
        );

        self::assertStringContainsString(
            'private function markAsUpdated()',
            $entity
        );
    }

    public function testEvidenceTemplatesExposeProtectedCrud(): void
    {
        $root = dirname(__DIR__, 2);

        $edit = file_get_contents(
            $root . '/templates/evidence/edit.html.twig'
        );

        $show = file_get_contents(
            $root . '/templates/evidence/show.html.twig'
        );

        self::assertIsString($edit);
        self::assertIsString($show);

        self::assertStringContainsString(
            'app_evidence_update',
            $edit
        );

        self::assertStringContainsString(
            'app_evidence_delete',
            $edit
        );

        self::assertStringContainsString(
            'evidence_update_',
            $edit
        );

        self::assertStringContainsString(
            'evidence_delete_',
            $edit
        );

        self::assertStringContainsString(
            'aria-labelledby',
            $edit
        );

        self::assertStringContainsString(
            'aria-describedby',
            $edit
        );

        self::assertStringContainsString(
            'app_evidence_edit',
            $show
        );
    }

    public function testTrackingScalarIdContractRemainsPreserved(): void
    {
        $root = dirname(__DIR__, 2);

        $tracking = file_get_contents(
            $root .
            '/src/Tracking/Infrastructure/Persistence/' .
            'Doctrine/Entity/TrackingRecord.php'
        );

        self::assertIsString($tracking);

        self::assertSame(
            0,
            substr_count(
                $tracking,
                'ManyToOne'
            )
        );

        self::assertSame(
            0,
            substr_count(
                $tracking,
                'JoinColumn'
            )
        );

        self::assertStringContainsString(
            "name: 'tenant_id', type: 'uuid'",
            $tracking
        );

        self::assertStringContainsString(
            "name: 'student_id', type: 'uuid'",
            $tracking
        );
    }
}
