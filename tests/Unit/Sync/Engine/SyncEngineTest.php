<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync\Engine;

use App\Sync\Domain\Contract\SyncEntityState;
use App\Sync\Domain\Contract\SyncOperation;
use App\Sync\Domain\Engine\SyncEngine;
use App\Sync\Domain\Policy\IdempotencyPolicy;
use App\Sync\Domain\Policy\VersionTransitionPolicy;
use App\Sync\Domain\Registry\InMemoryIdempotencyRegistry;
use App\Sync\Domain\ValueObject\SyncDecisionType;
use App\Sync\Domain\ValueObject\SyncEntityType;
use App\Sync\Domain\ValueObject\SyncOperationType;
use App\Sync\Domain\ValueObject\SyncRejectionReason;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class SyncEngineTest extends TestCase
{
    public function testNewOperationCanBeApplied(): void
    {
        $registry =
            new InMemoryIdempotencyRegistry();

        $engine = new SyncEngine(
            new IdempotencyPolicy($registry),
            new VersionTransitionPolicy()
        );

        $tenantId = Uuid::v7();
        $entityId = Uuid::v7();

        $operation = $this->operation(
            Uuid::v7(),
            $tenantId,
            $entityId,
            'Título A'
        );

        $decision = $engine->decide(
            $operation,
            new SyncEntityState(
                $tenantId,
                $entityId,
                3,
                true
            )
        );

        self::assertTrue(
            $decision->shouldApply()
        );

        $engine->markApplied(
            $operation
        );

        self::assertSame(
            1,
            $registry->count()
        );
    }

    public function testRetryOfSameOperationIsAlreadyProcessed(): void
    {
        $registry =
            new InMemoryIdempotencyRegistry();

        $engine = new SyncEngine(
            new IdempotencyPolicy($registry),
            new VersionTransitionPolicy()
        );

        $tenantId = Uuid::v7();
        $entityId = Uuid::v7();
        $operationId = Uuid::v7();

        $operation = $this->operation(
            $operationId,
            $tenantId,
            $entityId,
            'Título A'
        );

        $state = new SyncEntityState(
            $tenantId,
            $entityId,
            3,
            true
        );

        self::assertTrue(
            $engine
                ->decide($operation, $state)
                ->shouldApply()
        );

        $engine->markApplied(
            $operation
        );

        $retry = $engine->decide(
            $operation,
            $state
        );

        self::assertSame(
            SyncDecisionType::ALREADY_PROCESSED,
            $retry->type()
        );
    }

    public function testSameOperationIdWithDifferentPayloadIsRejected(): void
    {
        $registry =
            new InMemoryIdempotencyRegistry();

        $engine = new SyncEngine(
            new IdempotencyPolicy($registry),
            new VersionTransitionPolicy()
        );

        $tenantId = Uuid::v7();
        $entityId = Uuid::v7();
        $operationId = Uuid::v7();

        $first = $this->operation(
            $operationId,
            $tenantId,
            $entityId,
            'Título original'
        );

        $state = new SyncEntityState(
            $tenantId,
            $entityId,
            3,
            true
        );

        $engine->markApplied(
            $first
        );

        $collision = $this->operation(
            $operationId,
            $tenantId,
            $entityId,
            'Contenido diferente'
        );

        $decision = $engine->decide(
            $collision,
            $state
        );

        self::assertSame(
            SyncDecisionType::REJECT,
            $decision->type()
        );

        self::assertSame(
            SyncRejectionReason::IDEMPOTENCY_COLLISION,
            $decision->reason()
        );
    }

    private function operation(
        Uuid $operationId,
        Uuid $tenantId,
        Uuid $entityId,
        string $title
    ): SyncOperation {
        return new SyncOperation(
            operationId: $operationId,
            tenantId: $tenantId,
            deviceId: Uuid::v7(),
            entityType: SyncEntityType::EVIDENCE,
            entityId: $entityId,
            operationType: SyncOperationType::UPDATE,
            baseVersion: 3,
            payload: [
                'title' => $title,
            ],
            occurredAt: new \DateTimeImmutable(
                '2026-08-07T20:00:00-05:00'
            )
        );
    }
}
