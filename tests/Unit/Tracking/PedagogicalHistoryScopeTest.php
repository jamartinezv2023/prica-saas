<?php

declare(strict_types=1);

namespace App\Tests\Unit\Tracking;

use App\Tracking\Application\Query\PedagogicalHistory;
use App\Tracking\Application\Query\StudentTrackingHistory;
use App\Tracking\Application\Query\TeacherEnvironmentalContext;
use App\Tracking\Domain\Model\TrackingRecord;
use App\Tracking\Domain\Port\TrackingRecordRepository;
use App\Tracking\Domain\ValueObject\TrackingCategory;
use PHPUnit\Framework\TestCase;

final class PedagogicalHistoryScopeTest extends TestCase
{
    private function record(string $id, TrackingCategory $category, ?string $group, ?string $subject = null, string $tenant = 'tenant', string $student = 'student', string $day = '2026-01-05'): TrackingRecord
    {
        $now = new \DateTimeImmutable($day);

        return new TrackingRecord($id, $tenant, $student, 'teacher', $category, 'Synthetic QA', 'Synthetic content', $now, $now, $group, $subject);
    }

    public function testTeacherHistoryProjectsOnlyAuthorizedActiveCategoriesAndContext(): void
    {
        $rows = [
            $this->record('1', TrackingCategory::PEDAGOGICAL_HISTORY, null),
            $this->record('2', TrackingCategory::INCLUSION_PIAR, 'g1'),
            $this->record('3', TrackingCategory::ENVIRONMENTAL_MANAGEMENT, 'g1', 's1'),
            $this->record('4', TrackingCategory::ENVIRONMENTAL_MANAGEMENT, 'g2', 's1'),
            $this->record('5', TrackingCategory::ENVIRONMENTAL_MANAGEMENT, 'g1', 's2'),
            $this->record('6', TrackingCategory::INCLUSION_PIAR, 'g2'),
            $this->record('7', TrackingCategory::DISCIPLINE, 'g1'),
            $this->record('8', TrackingCategory::INCLUSION_PIAR, 'g1', null, 'other-tenant'),
            $this->record('9', TrackingCategory::INCLUSION_PIAR, 'g1', null, 'tenant', 'other-student'),
            $this->record('10', TrackingCategory::ENVIRONMENTAL_MANAGEMENT, 'g1'),
            $this->record('11', TrackingCategory::INCLUSION_PIAR, 'g1'),
            $this->record('12', TrackingCategory::PEDAGOGICAL_HISTORY, 'g2'),
            $this->record('13', TrackingCategory::PEDAGOGICAL_HISTORY, 'g1', 's2'),
            $this->record('14', TrackingCategory::ENVIRONMENTAL_MANAGEMENT, 'g1', 's1', day: '2026-01-06'),
        ];
        $rows[10]->archive();
        $repo = $this->createMock(TrackingRecordRepository::class);
        $repo->expects(self::exactly(2))->method('findStudentHistory')->with('tenant', 'student')->willReturn($rows);
        $query = new PedagogicalHistory(new StudentTrackingHistory($repo));
        $ids = array_map(static fn(TrackingRecord $record): string => $record->id(), $query->forAuthorizedGroup('tenant', 'student', 'g1', ['s1']));
        self::assertSame(['14', '3', '2', '1'], $ids);
        self::assertSame(['1', '12', '13'], array_map(static fn(TrackingRecord $record): string => $record->id(), $query('tenant', 'student')));
    }

    public function testEnvironmentalTupleNeverCombinesDifferentAuthorizedGroups(): void
    {
        $scope = ['g1' => ['subjects' => ['s1'], 'students' => ['i1']], 'g2' => ['subjects' => ['s2'], 'students' => ['i2']]];
        self::assertTrue(TeacherEnvironmentalContext::allowsTuple($scope, 'g1', 's1', 'i1'));
        self::assertTrue(TeacherEnvironmentalContext::allowsTuple($scope, 'g2', 's2', 'i2'));
        self::assertFalse(TeacherEnvironmentalContext::allowsTuple($scope, 'g1', 's2', 'i1'));
        self::assertFalse(TeacherEnvironmentalContext::allowsTuple($scope, 'g1', 's1', 'i2'));
        self::assertFalse(TeacherEnvironmentalContext::allowsTuple($scope, 'g2', 's1', 'i2'));
        self::assertFalse(TeacherEnvironmentalContext::allowsTuple($scope, '', 's1', 'i1'));
        self::assertFalse(TeacherEnvironmentalContext::allowsTuple($scope, 'g1', '', 'i1'));
        self::assertFalse(TeacherEnvironmentalContext::allowsTuple($scope, 'g1', 's1', ''));
        self::assertFalse(TeacherEnvironmentalContext::allowsTuple([], 'g1', 's1', 'i1'));
    }
}
