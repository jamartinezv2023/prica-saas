<?php

declare(strict_types=1);

namespace App\Tracking\Application\Query;

use App\Tracking\Domain\Model\TrackingRecord;
use App\Tracking\Domain\ValueObject\TrackingCategory;
use App\Tracking\Domain\ValueObject\TrackingRecordStatus;

final readonly class PedagogicalHistory
{
    public function __construct(private StudentTrackingHistory $studentTrackingHistory)
    {
    }

    /** @return list<TrackingRecord> */
    public function __invoke(string $tenantId, string $studentId): array
    {
        return array_values(array_filter(
            ($this->studentTrackingHistory)($tenantId, $studentId),
            static fn (TrackingRecord $record): bool =>
                TrackingCategory::PEDAGOGICAL_HISTORY === $record->category()
        ));
    }
    /**
     * Scoped projection for the teacher history; the Student360 contract stays unchanged.
     * @param list<string> $subjectIds
     * @return list<TrackingRecord>
     */
    public function forAuthorizedGroup(string $tenantId, string $studentId, string $groupId, array $subjectIds): array
    {
        $records = array_values(array_filter(
            ($this->studentTrackingHistory)($tenantId, $studentId),
            static function (TrackingRecord $r) use ($tenantId, $studentId, $groupId, $subjectIds): bool {
                if (!$r->belongsToTenant($tenantId) || $r->studentId() !== $studentId
                    || $r->status() !== TrackingRecordStatus::ACTIVE) {
                    return false;
                }
                return match ($r->category()) {
                    TrackingCategory::PEDAGOGICAL_HISTORY => ($r->academicGroupId() === $groupId || $r->academicGroupId() === null)
                        && ($r->subjectId() === null || in_array($r->subjectId(), $subjectIds, true)),
                    TrackingCategory::INCLUSION_PIAR => $r->academicGroupId() === $groupId,
                    TrackingCategory::ENVIRONMENTAL_MANAGEMENT => $r->academicGroupId() === $groupId
                        && in_array($r->subjectId(), $subjectIds, true),
                    default => false,
                };
            }
        ));
        usort($records, static fn (TrackingRecord $a, TrackingRecord $b): int =>
            ($b->occurredAt() <=> $a->occurredAt()) ?: strcmp($b->id(), $a->id()));
        return $records;
    }
}
