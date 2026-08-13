<?php

declare(strict_types=1);

namespace App\Sync\Application\Service;

use App\Sync\Application\Cursor\PreserveClientCursorPolicy;
use App\Sync\Application\Port\SyncCursorPolicy;
use App\Sync\Application\Port\SyncOperationProcessor;
use App\Sync\Application\Result\SyncOperationResult;
use App\Sync\Domain\Contract\SyncEnvelope;
use App\Sync\Domain\Contract\SyncResult;
use App\Sync\Domain\Policy\ConflictDetector;
use App\Sync\Domain\ValueObject\SyncDecisionType;
use App\Sync\Domain\ValueObject\SyncStatus;

final readonly class SyncEnvelopeProcessor
{
    public function __construct(
        private SyncOperationProcessor $operationProcessor,
        private SyncCursorPolicy $cursorPolicy =
            new PreserveClientCursorPolicy(),
        private ConflictDetector $conflictDetector =
            new ConflictDetector()
    ) {}

    public function process(
        SyncEnvelope $envelope
    ): SyncResult {
        $statuses = [];
        $conflicts = [];

        foreach ($envelope->operations() as $operation) {
            $operationResult = $this
                ->operationProcessor
                ->process($operation);

            $status = $this->statusFor(
                $operationResult
            );

            if (SyncStatus::CONFLICT === $status) {
                /*
                 * ConflictDetector trabaja con SyncDecision.
                 * Reconstruimos únicamente la decisión REJECT
                 * que originó este resultado individual.
                 */
                $decision = \App\Sync\Domain\Contract\SyncDecision::reject(
                    $operationResult->reason()
                        ?? throw new \LogicException(
                            'Un conflicto requiere causa de rechazo.'
                        ),
                    $operationResult->serverVersion()
                );

                $conflict = $this
                    ->conflictDetector
                    ->detect(
                        $operation,
                        $decision
                    );

                if (null === $conflict) {
                    throw new \LogicException(
                        'El resultado fue clasificado como conflicto '
                        . 'pero ConflictDetector no produjo uno.'
                    );
                }

                $conflicts[] = $conflict;
            }

            $statuses[
                $operation
                    ->operationId()
                    ->toRfc4122()
            ] = $status;
        }

        $cursor = $this
            ->cursorPolicy
            ->cursorFor($envelope);

        return new SyncResult(
            envelopeId: $envelope->envelopeId(),
            cursor: $cursor,
            operationStatuses: $statuses,
            conflicts: $conflicts,
            processedAt: new \DateTimeImmutable()
        );
    }

    private function statusFor(
        SyncOperationResult $result
    ): SyncStatus {
        return match ($result->decision()) {
            SyncDecisionType::APPLY,
            SyncDecisionType::ALREADY_PROCESSED,
            SyncDecisionType::ALREADY_APPLIED
                => SyncStatus::ACCEPTED,

            SyncDecisionType::REJECT
                => $this->statusForRejection(
                    $result
                ),

            SyncDecisionType::CONFLICT
                => SyncStatus::CONFLICT,
        };
    }

    private function statusForRejection(
        SyncOperationResult $result
    ): SyncStatus {
        return \App\Sync\Domain\ValueObject\SyncRejectionReason::VERSION_MISMATCH
            === $result->reason()
            ? SyncStatus::CONFLICT
            : SyncStatus::REJECTED;
    }
}
