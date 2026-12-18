<?php

declare(strict_types=1);

namespace App\Tracking\Domain\Port;

use App\Tracking\Domain\Model\TrackingRecord;

interface TrackingRecordRepository
{
    public function save(
        TrackingRecord $record
    ): void;

    public function findById(
        string $tenantId,
        string $id
    ): ?TrackingRecord;

    /**
     * @return list<TrackingRecord>
     */
    public function findStudentHistory(
        string $tenantId,
        string $studentId
    ): array;
}
