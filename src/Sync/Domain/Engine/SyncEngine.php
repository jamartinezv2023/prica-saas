<?php

declare(strict_types=1);

namespace App\Sync\Domain\Engine;

use App\Sync\Domain\Contract\SyncDecision;
use App\Sync\Domain\Contract\SyncEntityState;
use App\Sync\Domain\Contract\SyncOperation;
use App\Sync\Domain\Policy\IdempotencyPolicy;
use App\Sync\Domain\Policy\VersionTransitionPolicy;

final readonly class SyncEngine
{
    public function __construct(
        private IdempotencyPolicy $idempotencyPolicy,
        private VersionTransitionPolicy $versionPolicy
    ) {}

    public function decide(
        SyncOperation $operation,
        SyncEntityState $state
    ): SyncDecision {
        $idempotencyDecision =
            $this->idempotencyPolicy->evaluate(
                $operation
            );

        if (null !== $idempotencyDecision) {
            return $idempotencyDecision;
        }

        return $this->versionPolicy->evaluate(
            $operation,
            $state
        );
    }

    public function markApplied(
        SyncOperation $operation
    ): void {
        $this->idempotencyPolicy->register(
            $operation
        );
    }
}
