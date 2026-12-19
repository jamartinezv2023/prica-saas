<?php

declare(strict_types=1);

namespace App\Tests\Unit\Evidence;

use App\Evidence\Application\Query\EvidenceSearch;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class R19_R3_C_EvidenceSearchIsolationTest extends TestCase
{
    private function service(): EvidenceSearch
    {
        return new EvidenceSearch($this->createMock(EntityManagerInterface::class));
    }

    public function testInvalidUuidIsCurrentlyDiscardedRatherThanRejected(): void
    {
        $filters = $this->service()->normalizeFilters(['campus' => 'invalid-uuid']);
        self::assertSame('', $filters['campus']);
    }

    public function testValidUuidIsPreserved(): void
    {
        $uuid = '123e4567-e89b-42d3-a456-426614174000';
        $filters = $this->service()->normalizeFilters(['campus' => $uuid]);
        self::assertSame($uuid, $filters['campus']);
    }

    public function testAllSupportedUuidFiltersDiscardInvalidValues(): void
    {
        foreach (['campus', 'area', 'period', 'grade', 'group', 'student', 'subject'] as $key) {
            $filters = $this->service()->normalizeFilters([$key => 'invalid-uuid']);
            self::assertSame('', $filters[$key], $key);
        }
    }

    public function testSummaryOfEmptyEvidenceListIsZero(): void
    {
        $summary = $this->service()->summary([]);
        self::assertSame(0, $summary['total']);
        self::assertSame(0, array_sum($summary['byStatus']));
    }

    public function testSearchSourceRetainsMandatoryTenantPredicate(): void
    {
        $source = file_get_contents(dirname(__DIR__, 3) . '/src/Evidence/Application/Query/EvidenceSearch.php');
        self::assertIsString($source);
        self::assertStringContainsString("->andWhere('IDENTITY(e.tenant) = :tenantId')", $source);
        self::assertStringContainsString("->setParameter('tenantId', \$tenant->id(), 'uuid')", $source);
    }

    public function testFilterOptionsSourceRetainsTenantConstraints(): void
    {
        $source = file_get_contents(dirname(__DIR__, 3) . '/src/Evidence/Application/Query/EvidenceSearch.php');
        self::assertIsString($source);
        foreach (['Campus', 'SubjectArea', 'AcademicGrade', 'AcademicGroup', 'Student', 'Subject', 'AcademicPeriod'] as $entity) {
            self::assertStringContainsString('getRepository(' . $entity . '::class)', $source);
        }
        self::assertGreaterThanOrEqual(7, substr_count($source, "'tenant' => \$tenant"));
    }
}
