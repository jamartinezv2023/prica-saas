<?php

declare(strict_types=1);

namespace App\Sync\Domain\Policy;

use App\Sync\Domain\Contract\SyncDecision;
use App\Sync\Domain\Contract\SyncOperation;
use App\Sync\Domain\Registry\IdempotencyRegistry;
use App\Sync\Domain\ValueObject\SyncRejectionReason;

final readonly class IdempotencyPolicy
{
    public function __construct(
        private IdempotencyRegistry $registry
    ) {}

    public function evaluate(
        SyncOperation $operation
    ): ?SyncDecision {
        $existingFingerprint =
            $this->registry->fingerprintFor(
                $operation->operationId()
            );

        if (null === $existingFingerprint) {
            return null;
        }

        if (
            $existingFingerprint
            === $operation->fingerprint()
        ) {
            return SyncDecision::alreadyProcessed();
        }

        return SyncDecision::reject(
            SyncRejectionReason::IDEMPOTENCY_COLLISION
        );
    }

    public function register(
        SyncOperation $operation
    ): void {
        $this->registry->register(
            $operation->operationId(),
            $operation->fingerprint()
        );
    }
}
