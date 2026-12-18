<?php

declare(strict_types=1);

namespace App\Tracking\Infrastructure\Persistence\InMemory;

use App\Tracking\Domain\Model\TrackingRecord;
use App\Tracking\Domain\Port\TrackingRecordRepository;

final class InMemoryTrackingRecordRepository implements
    TrackingRecordRepository
{
    /**
     * @var array<string, TrackingRecord>
     */
    private array $records = [];

    public function save(
        TrackingRecord $record
    ): void {
        $this->records[
            $this->key(
                $record->tenantId(),
                $record->id()
            )
        ] = $record;
    }

    public function findById(
        string $tenantId,
        string $id
    ): ?TrackingRecord {
        return $this->records[
            $this->key(
                $tenantId,
                $id
            )
        ] ?? null;
    }

    public function findStudentHistory(
        string $tenantId,
        string $studentId
    ): array {
        $result = [];

        foreach ($this->records as $record) {
            if (
                !$record->belongsToTenant(
                    $tenantId
                )
            ) {
                continue;
            }

            if (
                $record->studentId() !==
                $studentId
            ) {
                continue;
            }

            $result[] = $record;
        }

        usort(
            $result,
            static function (
                TrackingRecord $left,
                TrackingRecord $right
            ): int {
                $comparison =
                    $left->occurredAt()
                        <=>
                    $right->occurredAt();

                if ($comparison !== 0) {
                    return $comparison;
                }

                return strcmp(
                    $left->id(),
                    $right->id()
                );
            }
        );

        return $result;
    }

    private function key(
        string $tenantId,
        string $id
    ): string {
        return
            $tenantId .
            ':' .
            $id;
    }
}
