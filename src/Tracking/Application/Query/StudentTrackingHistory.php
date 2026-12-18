<?php

declare(strict_types=1);

namespace App\Tracking\Application\Query;

use App\Tracking\Domain\Model\TrackingRecord;
use App\Tracking\Domain\Port\TrackingRecordRepository;

final readonly class StudentTrackingHistory
{
    public function __construct(
        private TrackingRecordRepository $repository,
    ) {
    }

    /**
     * @return list<TrackingRecord>
     */
    public function __invoke(
        string $tenantId,
        string $studentId
    ): array {
        return $this->repository
            ->findStudentHistory(
                $tenantId,
                $studentId
            );
    }
}