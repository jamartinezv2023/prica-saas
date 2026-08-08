<?php

declare(strict_types=1);

namespace App\Sync\Domain\Policy;

use App\Sync\Domain\Contract\SyncDecision;
use App\Sync\Domain\Contract\SyncEntityState;
use App\Sync\Domain\Contract\SyncOperation;
use App\Sync\Domain\ValueObject\SyncOperationType;
use App\Sync\Domain\ValueObject\SyncRejectionReason;

final readonly class VersionTransitionPolicy
{
    public function evaluate(
        SyncOperation $operation,
        SyncEntityState $state
    ): SyncDecision {
        if (
            !$operation->tenantId()->equals(
                $state->tenantId()
            )
        ) {
            return SyncDecision::reject(
                SyncRejectionReason::TENANT_MISMATCH,
                $state->version()
            );
        }

        if (
            !$operation->entityId()->equals(
                $state->entityId()
            )
        ) {
            return SyncDecision::reject(
                SyncRejectionReason::ENTITY_NOT_FOUND,
                $state->version()
            );
        }

        if (!$state->exists()) {
            return $this->evaluateMissingEntity(
                $operation
            );
        }

        if (
            $operation->baseVersion()
            < $state->version()
        ) {
            return SyncDecision::reject(
                SyncRejectionReason::VERSION_MISMATCH,
                $state->version()
            );
        }

        if (
            $operation->baseVersion()
            > $state->version()
        ) {
            return SyncDecision::reject(
                SyncRejectionReason::CLIENT_AHEAD,
                $state->version()
            );
        }

        if (
            SyncOperationType::CREATE
            === $operation->operationType()
        ) {
            return SyncDecision::reject(
                SyncRejectionReason::VERSION_MISMATCH,
                $state->version()
            );
        }

        return SyncDecision::apply(
            $state->version()
        );
    }

    private function evaluateMissingEntity(
        SyncOperation $operation
    ): SyncDecision {
        if (
            SyncOperationType::CREATE
            === $operation->operationType()
        ) {
            if (0 !== $operation->baseVersion()) {
                return SyncDecision::reject(
                    SyncRejectionReason::CLIENT_AHEAD,
                    0
                );
            }

            return SyncDecision::apply(0);
        }

        if (
            SyncOperationType::DELETE
            === $operation->operationType()
        ) {
            return SyncDecision::alreadyApplied(0);
        }

        return SyncDecision::reject(
            SyncRejectionReason::ENTITY_NOT_FOUND,
            0
        );
    }
}
