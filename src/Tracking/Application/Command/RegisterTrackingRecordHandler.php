<?php

declare(strict_types=1);

namespace App\Tracking\Application\Command;

use App\Tracking\Domain\Model\TrackingRecord;
use App\Tracking\Domain\Port\TrackingRecordRepository;

final readonly class RegisterTrackingRecordHandler
{
    public function __construct(
        private TrackingRecordRepository $repository,
    ) {
    }

    public function __invoke(
        RegisterTrackingRecord $command
    ): TrackingRecord {
        $existing =
            $this->repository->findById(
                $command->tenantId,
                $command->id
            );

        if ($existing !== null) {
            throw new \DomainException(
                'Tracking record already exists.'
            );
        }

        $record =
            new TrackingRecord(
                id: $command->id,
                tenantId: $command->tenantId,
                studentId: $command->studentId,
                authorUserId: $command->authorUserId,
                category: $command->category,
                title: trim($command->title),
                content: trim($command->content),
                occurredAt: $command->occurredAt,
                createdAt: $command->createdAt,
                academicGroupId:
                    $command->academicGroupId,
                subjectId:
                    $command->subjectId,
                evidenceId:
                    $command->evidenceId,
            );

        $this->repository->save(
            $record
        );

        return $record;
    }
}