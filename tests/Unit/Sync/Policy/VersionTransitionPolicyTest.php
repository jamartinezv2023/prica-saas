<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync\Policy;

use App\Sync\Domain\Contract\SyncEntityState;
use App\Sync\Domain\Contract\SyncOperation;
use App\Sync\Domain\Policy\VersionTransitionPolicy;
use App\Sync\Domain\ValueObject\SyncDecisionType;
use App\Sync\Domain\ValueObject\SyncEntityType;
use App\Sync\Domain\ValueObject\SyncOperationType;
use App\Sync\Domain\ValueObject\SyncRejectionReason;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class VersionTransitionPolicyTest extends TestCase
{
    private VersionTransitionPolicy $policy;

    protected function setUp(): void
    {
        $this->policy =
            new VersionTransitionPolicy();
    }

    public function testAllowsCreateOfMissingEntity(): void
    {
        $tenantId = Uuid::v7();
        $entityId = Uuid::v7();

        $operation = $this->operation(
            $tenantId,
            $entityId,
            SyncOperationType::CREATE,
            0
        );

        $decision = $this->policy->evaluate(
            $operation,
            SyncEntityState::missing(
                $tenantId,
                $entityId
            )
        );

        self::assertTrue(
            $decision->shouldApply()
        );
    }

    public function testAllowsUpdateWhenVersionsMatch(): void
    {
        $tenantId = Uuid::v7();
        $entityId = Uuid::v7();

        $decision = $this->policy->evaluate(
            $this->operation(
                $tenantId,
                $entityId,
                SyncOperationType::UPDATE,
                4
            ),
            new SyncEntityState(
                $tenantId,
                $entityId,
                4,
                true
            )
        );

        self::assertSame(
            SyncDecisionType::APPLY,
            $decision->type()
        );
    }

    public function testDetectsStaleClientVersion(): void
    {
        $tenantId = Uuid::v7();
        $entityId = Uuid::v7();

        $decision = $this->policy->evaluate(
            $this->operation(
                $tenantId,
                $entityId,
                SyncOperationType::UPDATE,
                3
            ),
            new SyncEntityState(
                $tenantId,
                $entityId,
                5,
                true
            )
        );

        self::assertSame(
            SyncRejectionReason::VERSION_MISMATCH,
            $decision->reason()
        );

        self::assertSame(
            5,
            $decision->serverVersion()
        );
    }

    public function testDetectsClientAhead(): void
    {
        $tenantId = Uuid::v7();
        $entityId = Uuid::v7();

        $decision = $this->policy->evaluate(
            $this->operation(
                $tenantId,
                $entityId,
                SyncOperationType::UPDATE,
                8
            ),
            new SyncEntityState(
                $tenantId,
                $entityId,
                5,
                true
            )
        );

        self::assertSame(
            SyncRejectionReason::CLIENT_AHEAD,
            $decision->reason()
        );
    }

    public function testRepeatedDeleteOfMissingEntityIsAlreadyApplied(): void
    {
        $tenantId = Uuid::v7();
        $entityId = Uuid::v7();

        $decision = $this->policy->evaluate(
            $this->operation(
                $tenantId,
                $entityId,
                SyncOperationType::DELETE,
                5
            ),
            SyncEntityState::missing(
                $tenantId,
                $entityId
            )
        );

        self::assertSame(
            SyncDecisionType::ALREADY_APPLIED,
            $decision->type()
        );
    }

    public function testUpdateOfMissingEntityIsRejected(): void
    {
        $tenantId = Uuid::v7();
        $entityId = Uuid::v7();

        $decision = $this->policy->evaluate(
            $this->operation(
                $tenantId,
                $entityId,
                SyncOperationType::UPDATE,
                0
            ),
            SyncEntityState::missing(
                $tenantId,
                $entityId
            )
        );

        self::assertSame(
            SyncRejectionReason::ENTITY_NOT_FOUND,
            $decision->reason()
        );
    }

    public function testRejectsCrossTenantOperation(): void
    {
        $entityId = Uuid::v7();

        $decision = $this->policy->evaluate(
            $this->operation(
                Uuid::v7(),
                $entityId,
                SyncOperationType::UPDATE,
                1
            ),
            new SyncEntityState(
                Uuid::v7(),
                $entityId,
                1,
                true
            )
        );

        self::assertSame(
            SyncRejectionReason::TENANT_MISMATCH,
            $decision->reason()
        );
    }

    private function operation(
        Uuid $tenantId,
        Uuid $entityId,
        SyncOperationType $type,
        int $baseVersion
    ): SyncOperation {
        return new SyncOperation(
            operationId: Uuid::v7(),
            tenantId: $tenantId,
            deviceId: Uuid::v7(),
            entityType: SyncEntityType::EVIDENCE,
            entityId: $entityId,
            operationType: $type,
            baseVersion: $baseVersion,
            payload: SyncOperationType::DELETE === $type
                ? []
                : ['title' => 'Offline'],
            occurredAt: new \DateTimeImmutable()
        );
    }
}
