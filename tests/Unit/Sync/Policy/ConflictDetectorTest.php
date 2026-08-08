<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync\Policy;

use App\Sync\Domain\Contract\SyncDecision;
use App\Sync\Domain\Contract\SyncOperation;
use App\Sync\Domain\Policy\ConflictDetector;
use App\Sync\Domain\ValueObject\SyncConflictType;
use App\Sync\Domain\ValueObject\SyncEntityType;
use App\Sync\Domain\ValueObject\SyncOperationType;
use App\Sync\Domain\ValueObject\SyncRejectionReason;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ConflictDetectorTest extends TestCase
{
    public function testCreatesConflictForVersionMismatch(): void
    {
        $operation = $this->operation(
            baseVersion: 3
        );

        $decision = SyncDecision::reject(
            SyncRejectionReason::VERSION_MISMATCH,
            5
        );

        $conflict = (new ConflictDetector())->detect(
            $operation,
            $decision
        );

        self::assertNotNull(
            $conflict
        );

        self::assertSame(
            SyncConflictType::VERSION_MISMATCH,
            $conflict->type()
        );

        self::assertTrue(
            $conflict
                ->operationId()
                ->equals(
                    $operation->operationId()
                )
        );

        self::assertTrue(
            $conflict
                ->tenantId()
                ->equals(
                    $operation->tenantId()
                )
        );

        self::assertTrue(
            $conflict
                ->entityId()
                ->equals(
                    $operation->entityId()
                )
        );

        self::assertSame(
            3,
            $conflict->clientBaseVersion()
        );

        self::assertSame(
            5,
            $conflict->serverVersion()
        );
    }

    public function testReturnsNullForAcceptedDecision(): void
    {
        $conflict = (new ConflictDetector())->detect(
            $this->operation(
                baseVersion: 4
            ),
            SyncDecision::apply(4)
        );

        self::assertNull(
            $conflict
        );
    }

    public function testReturnsNullForNonVersionRejection(): void
    {
        $conflict = (new ConflictDetector())->detect(
            $this->operation(
                baseVersion: 4
            ),
            SyncDecision::reject(
                SyncRejectionReason::TENANT_MISMATCH,
                4
            )
        );

        self::assertNull(
            $conflict
        );
    }

    private function operation(
        int $baseVersion
    ): SyncOperation {
        return new SyncOperation(
            operationId: Uuid::v7(),
            tenantId: Uuid::v7(),
            deviceId: Uuid::v7(),
            entityType: SyncEntityType::EVIDENCE,
            entityId: Uuid::v7(),
            operationType: SyncOperationType::UPDATE,
            baseVersion: $baseVersion,
            payload: [
                'title' => 'Evidencia Offline',
            ],
            occurredAt: new \DateTimeImmutable(
                '2026-08-08T04:00:00-05:00'
            )
        );
    }
}
