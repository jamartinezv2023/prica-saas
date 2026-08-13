<?php

declare(strict_types=1);

namespace App\Sync\Application\Service;

use App\Sync\Application\Port\SyncEntityGateway;
use App\Sync\Application\Port\SyncJournalWriter;
use App\Sync\Application\Port\SyncOperationProcessor;
use App\Sync\Application\Port\SyncTransactionManager;
use App\Sync\Application\Result\SyncOperationResult;
use App\Sync\Domain\Contract\SyncDecision;
use App\Sync\Domain\Contract\SyncOperation;
use App\Sync\Domain\Engine\SyncEngine;
use App\Sync\Domain\ValueObject\SyncDecisionType;
use App\Sync\Infrastructure\Persistence\Doctrine\Entity\SyncJournalEntry;

final readonly class SyncApplicationService implements
    SyncOperationProcessor
{
    public function __construct(
        private SyncEngine $engine,
        private SyncEntityGateway $entityGateway,
        private SyncJournalWriter $journalWriter,
        private SyncTransactionManager $transactionManager
    ) {}

    public function process(
        SyncOperation $operation
    ): SyncOperationResult {
        return $this->transactionManager->transactional(
            function () use ($operation): SyncOperationResult {
                $state = $this->entityGateway->stateFor(
                    $operation
                );

                $decision = $this->engine->decide(
                    $operation,
                    $state
                );

                if (!$decision->shouldApply()) {
                    return $this->resultFromDecision(
                        $decision
                    );
                }

                $newState = $this->entityGateway->apply(
                    $operation
                );

                $journalEntry = new SyncJournalEntry(
                    operationId: $operation->operationId(),
                    tenantId: $operation->tenantId(),
                    deviceId: $operation->deviceId(),
                    entityType: $operation->entityType()->value,
                    entityId: $operation->entityId(),
                    operationType: $operation->operationType()->value,
                    baseVersion: $operation->baseVersion(),
                    fingerprint: $operation->fingerprint(),
                    decision: SyncDecisionType::APPLY->value,
                    payload: $operation->payload(),
                    occurredAt: $operation->occurredAt(),
                    rejectionReason: null,
                    serverVersion: $newState->version()
                );

                $this->journalWriter->save(
                    $journalEntry
                );

                /*
                 * El journal debe estar administrado por Doctrine antes
                 * de registrar la idempotencia.
                 *
                 * DoctrineIdempotencyRegistry utiliza sync_journal como
                 * fuente persistente de verdad.
                 */
                $this->engine->markApplied(
                    $operation
                );

                return new SyncOperationResult(
                    SyncDecisionType::APPLY,
                    null,
                    $newState->version()
                );
            }
        );
    }

    private function resultFromDecision(
        SyncDecision $decision
    ): SyncOperationResult {
        return new SyncOperationResult(
            $decision->type(),
            $decision->reason(),
            $decision->serverVersion()
        );
    }
}
