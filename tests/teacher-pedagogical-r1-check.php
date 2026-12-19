<?php

declare(strict_types=1);
require dirname(__DIR__) . '/vendor/autoload.php';

use App\Tracking\Application\Query\PedagogicalHistory;
use App\Tracking\Application\Query\StudentTrackingHistory;
use App\Tracking\Application\Query\TeacherEnvironmentalContext;
use App\Tracking\Domain\Model\TrackingRecord;
use App\Tracking\Domain\Port\TrackingRecordRepository;
use App\Tracking\Domain\ValueObject\TrackingCategory as C;

function check(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException($label);
    }
}
$now = new DateTimeImmutable('2026-12-18');
$record = static fn($id, $category, $group, $subject = null, $tenant = 'tenant', $student = 'student') =>
    new TrackingRecord($id, $tenant, $student, 'teacher', $category, 'QA', 'Synthetic', $now, $now, $group, $subject);
$rows = [
    $record('1', C::PEDAGOGICAL_HISTORY, null),
    $record('2', C::INCLUSION_PIAR, 'g1'),
    $record('3', C::ENVIRONMENTAL_MANAGEMENT, 'g1', 's1'),
    $record('4', C::ENVIRONMENTAL_MANAGEMENT, 'g2', 's1'),
    $record('5', C::ENVIRONMENTAL_MANAGEMENT, 'g1', 's2'),
    $record('6', C::INCLUSION_PIAR, 'g2'),
    $record('7', C::DISCIPLINE, 'g1'),
    $record('8', C::INCLUSION_PIAR, 'g1', null, 'wrong'),
    $record('9', C::INCLUSION_PIAR, 'g1', null, 'tenant', 'wrong'),
    $record('10', C::ENVIRONMENTAL_MANAGEMENT, 'g1', null),
    $record('11', C::INCLUSION_PIAR, 'g1'),
    $record('12', C::PEDAGOGICAL_HISTORY, 'g2'),
];
$rows[10]->archive();
$repo = new class ($rows) implements TrackingRecordRepository {
    /** @param list<TrackingRecord> $rows */
    public function __construct(private array $rows) {}
    public function save(TrackingRecord $record): void
    {
        throw new LogicException('READ_ONLY');
    }
    public function findById(string $tenantId, string $id): ?TrackingRecord
    {
        return null;
    }
    public function findStudentHistory(string $tenantId, string $studentId): array
    {
        return $this->rows;
    }
};
$query = new PedagogicalHistory(new StudentTrackingHistory($repo));
$ids = array_map(static fn(TrackingRecord $r) => $r->id(), $query->forAuthorizedGroup('tenant', 'student', 'g1', ['s1']));
check($ids === ['3','2','1'], 'HISTORY_SCOPE_CATEGORY_TENANT_STUDENT_STATUS_ORDER');
check(count($query('tenant', 'student')) === 2, 'EXISTING_STUDENT360_CONTRACT');
$scope = ['g1' => ['subjects' => ['s1'],'students' => ['i1']], 'g2' => ['subjects' => ['s2'],'students' => ['i2']]];
foreach ([['g1','s1','i1',true],['g2','s2','i2',true],['g1','s2','i1',false],['g1','s1','i2',false],['g2','s1','i2',false],['','s1','i1',false],['g1','','i1',false],['g1','s1','',false],['other','s1','i1',false]] as [$g,$s,$i,$expected]) {
    check(TeacherEnvironmentalContext::allowsTuple($scope, $g, $s, $i) === $expected, 'CONTEXT_MATRIX');
}
check(!TeacherEnvironmentalContext::allowsTuple([], 'g1', 's1', 'i1'), 'EMPTY_SCOPE_DENIES');
echo "PEDAGOGICAL_PROJECTION_AND_TUPLE_REGRESSION=PASS\n";
