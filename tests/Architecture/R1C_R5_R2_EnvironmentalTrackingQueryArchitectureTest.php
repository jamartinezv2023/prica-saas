<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;

final class R1C_R5_R2_EnvironmentalTrackingQueryArchitectureTest
    extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
    }

    public function testQueryPortIsSeparatedFromDomainRepository(): void
    {
        $port = $this->read(
            'src/Tracking/Application/Query/' .
            'EnvironmentalTrackingQuery.php'
        );

        $repository = $this->read(
            'src/Tracking/Domain/Port/' .
            'TrackingRecordRepository.php'
        );

        self::assertStringContainsString(
            'interface EnvironmentalTrackingQuery',
            $port
        );

        self::assertStringNotContainsString(
            'EnvironmentalTrackingCriteria',
            $repository
        );
    }

    public function testDoctrineQueryAlwaysScopesTenantAndCategory(): void
    {
        $source = $this->read(
            'src/Tracking/Infrastructure/Persistence/' .
            'Doctrine/Query/' .
            'DoctrineEnvironmentalTrackingQuery.php'
        );

        self::assertStringContainsString(
            'tracking.tenantId = :tenantId',
            $source
        );

        self::assertStringContainsString(
            'tracking.category = :category',
            $source
        );

        self::assertStringContainsString(
            'TrackingCategory::ENVIRONMENTAL_MANAGEMENT->value',
            $source
        );
    }

    public function testSupportedFiltersAreExplicit(): void
    {
        $source = $this->read(
            'src/Tracking/Application/Query/' .
            'EnvironmentalTrackingCriteria.php'
        );

        foreach ([
            'studentId',
            'academicGroupId',
            'subjectId',
            'evidenceId',
            'from',
            'to',
            'limit',
            'offset',
            'scope',
            'recordId',
        ] as $filter) {
            self::assertStringContainsString(
                $filter,
                $source
            );
        }
    }

    public function testQueryDoesNotMutateTrackingRecords(): void
    {
        $source = $this->read(
            'src/Tracking/Infrastructure/Persistence/' .
            'Doctrine/Query/' .
            'DoctrineEnvironmentalTrackingQuery.php'
        );

        self::assertStringNotContainsString(
            '->persist(',
            $source
        );

        self::assertStringNotContainsString(
            '->remove(',
            $source
        );

        self::assertStringNotContainsString(
            '->flush(',
            $source
        );
    }

    private function read(string $relative): string
    {
        $path = $this->root . '/' . $relative;

        self::assertFileExists($path);

        $content = file_get_contents($path);

        self::assertIsString($content);

        return $content;
    }
}