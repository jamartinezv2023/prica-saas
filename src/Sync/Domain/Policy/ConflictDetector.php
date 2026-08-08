<?php

declare(strict_types=1);

namespace App\Sync\Domain\Policy;

use App\Sync\Domain\Contract\SyncConflict;
use App\Sync\Domain\Contract\SyncDecision;
use App\Sync\Domain\Contract\SyncOperation;
use App\Sync\Domain\ValueObject\SyncConflictType;
use App\Sync\Domain\ValueObject\SyncRejectionReason;
use Symfony\Component\Uid\Uuid;

final readonly class ConflictDetector
{
    public function detect(
        SyncOperation $operation,
        SyncDecision $decision
    ): ?SyncConflict {
        if (!$decision->isRejected()) {
            return null;
        }

        $reason = $decision->reason();

        if (
            SyncRejectionReason::VERSION_MISMATCH
            !== $reason
        ) {
            return null;
        }

        return new SyncConflict(
            conflictId: Uuid::v7(),
            operationId: $operation->operationId(),
            tenantId: $operation->tenantId(),
            entityType: $operation->entityType(),
            entityId: $operation->entityId(),
            type: SyncConflictType::VERSION_MISMATCH,
            clientBaseVersion: $operation->baseVersion(),
            serverVersion: $decision->serverVersion(),
            details: [],
            detectedAt: new \DateTimeImmutable()
        );
    }
}
