<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;

final class R1C_R5_R2_EnvironmentalManagementArchitectureTest
    extends TestCase
{
    private string $controller;
    private string $template;

    protected function setUp(): void
    {
        $root = dirname(__DIR__, 2);

        $this->controller = (string) file_get_contents(
            $root .
            '/src/Controller/EnvironmentalManagementController.php'
        );

        $this->template = (string) file_get_contents(
            $root .
            '/templates/environmental_management/index.html.twig'
        );
    }

    public function testTransactionalContractIsPresent(): void
    {
        self::assertStringContainsString(
            "name: 'app_environmental_management_create'",
            $this->controller
        );

        self::assertStringContainsString(
            'RegisterTrackingRecordHandler',
            $this->controller
        );

        self::assertStringContainsString(
            'TrackingCategory::ENVIRONMENTAL_MANAGEMENT',
            $this->controller
        );

        self::assertStringContainsString(
            "'environmental_management_create'",
            $this->controller
        );
    }

    public function testContextAuthorizationIsRequiredOnWriteAndRead(): void
    {
        $policy = (string) file_get_contents(dirname(__DIR__, 2).'/src/Tracking/Application/Query/TeacherEnvironmentalContext.php');
        foreach (['TeacherAssignmentAccessPolicy', 'Enrollment::STATUS_ACTIVE', 'tenant()->id()->equals', 'allowsRegistration', 'evidenceMatches'] as $guard) {
            self::assertStringContainsString($guard, $policy);
        }
        foreach (['allowsRegistration', 'scope: $scope', "ROLE_TEACHER", 'evidenceScope', 'academicGroupId:', 'subjectId:', 'evidenceId:'] as $guard) {
            self::assertStringContainsString($guard, $this->controller);
        }
    }

    public function testAccessibleFormAndEmptyStudentStateArePresent(): void
    {
        self::assertStringContainsString(
            '<main',
            $this->template
        );

        self::assertStringContainsString(
            '<label',
            $this->template
        );

        self::assertStringContainsString(
            'aria-labelledby',
            $this->template
        );

        self::assertStringContainsString(
            'students is empty',
            $this->template
        );

        self::assertStringContainsString(
            'aria-disabled="true"',
            $this->template
        );

        self::assertStringContainsString(
            "csrf_token('environmental_management_create')",
            $this->template
        );
    }

    public function testEnvironmentalHistoryUsesDedicatedQueryPort(): void
    {
        self::assertStringContainsString(
            'private readonly EnvironmentalTrackingQuery $environmentalQuery',
            $this->controller
        );

        self::assertStringContainsString(
            'public function __construct(',
            $this->controller
        );

        self::assertStringNotContainsString(
            'EntityManagerInterface $entityManager,' . PHP_EOL
                . '        EnvironmentalTrackingQuery $environmentalQuery',
            $this->controller
        );

        self::assertStringContainsString(
            'EnvironmentalTrackingCriteria',
            $this->controller
        );

        self::assertStringContainsString(
            'tenantId: $tenant->id()->toRfc4122()',
            $this->controller
        );

        self::assertStringContainsString(
            'limit: self::PAGE_SIZE',
            $this->controller
        );

        self::assertStringContainsString(
            'offset: ($page - 1) * self::PAGE_SIZE',
            $this->controller
        );

        self::assertStringContainsString(
            '$this->environmentalQuery->count($criteria)',
            $this->controller
        );

        self::assertStringContainsString(
            '$this->environmentalQuery->search($criteria)',
            $this->controller
        );

        self::assertStringNotContainsString(
            'getRepository(TrackingRecord::class)',
            $this->controller
        );

        self::assertStringNotContainsString(
            'use App\\Tracking\\Infrastructure\\Persistence\\Doctrine\\Entity\\TrackingRecord;',
            $this->controller
        );
    }

    public function testEnvironmentalFiltersRemainTenantBound(): void
    {
        self::assertStringContainsString(
            'allowedFilterId(',
            $this->controller
        );

        self::assertStringContainsString(
            "'Uno de los filtros no pertenece al contexto docente.'",
            $this->controller
        );

        self::assertStringContainsString(
            '$viewData[\'students\']',
            $this->controller
        );

        self::assertStringContainsString(
            '$viewData[\'academic_groups\']',
            $this->controller
        );

        self::assertStringContainsString(
            '$viewData[\'subjects\']',
            $this->controller
        );

        self::assertStringContainsString(
            '$viewData[\'evidences\']',
            $this->controller
        );
    }

    public function testHistoryUiIsAccessibleAndFilterable(): void
    {
        self::assertStringContainsString(
            'Historial ambiental',
            $this->template
        );

        self::assertStringContainsString(
            'Filtros del historial ambiental',
            $this->template
        );

        self::assertStringContainsString(
            'aria-live="polite"',
            $this->template
        );

        self::assertStringContainsString(
            '<caption class="visually-hidden">',
            $this->template
        );

        self::assertStringContainsString(
            'Paginación del historial ambiental',
            $this->template
        );

        self::assertStringContainsString(
            'environmental_records',
            $this->template
        );

        self::assertStringContainsString(
            '{% for record in environmental_records %}',
            $this->template
        );

        self::assertStringContainsString(
            'environmental_filters.student_id',
            $this->template
        );

        self::assertStringContainsString(
            'environmental_filters.academic_group_id',
            $this->template
        );

        self::assertStringContainsString(
            'environmental_filters.subject_id',
            $this->template
        );

        self::assertStringContainsString(
            'environmental_filters.evidence_id',
            $this->template
        );

        self::assertStringContainsString(
            'environmental_filters.from_value',
            $this->template
        );

        self::assertStringContainsString(
            'environmental_filters.to_value',
            $this->template
        );

        self::assertStringContainsString(
            '{% if visible_evidence[record.id]|default(false) %}',
            $this->template
        );

        self::assertStringContainsString(
            "'app_evidence_show'",
            $this->template
        );

        foreach ([
            'for="filter-student"',
            'id="filter-student"',
            'for="filter-group"',
            'id="filter-group"',
            'for="filter-subject"',
            'id="filter-subject"',
            'for="filter-evidence"',
            'id="filter-evidence"',
            'for="filter-from"',
            'id="filter-from"',
            'for="filter-to"',
            'id="filter-to"',
        ] as $semanticControl) {
            self::assertStringContainsString(
                $semanticControl,
                $this->template
            );
        }
    }

    public function testEnvironmentalSurfaceHasNoKnownMojibake(): void
    {
        foreach ([
            'GestiÃ',
            'instituciÃ',
            'tÃ­tulo',
            'descripciÃ',
            'gestiÃ',
        ] as $broken) {
            self::assertStringNotContainsString(
                $broken,
                $this->controller
            );

            self::assertStringNotContainsString(
                $broken,
                $this->template
            );
        }
    }
}
