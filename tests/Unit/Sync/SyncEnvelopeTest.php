<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync;

use App\Sync\Domain\Contract\SyncCursor;
use App\Sync\Domain\Contract\SyncEnvelope;
use App\Sync\Domain\Contract\SyncOperation;
use App\Sync\Domain\ValueObject\SyncEntityType;
use App\Sync\Domain\ValueObject\SyncOperationType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class SyncEnvelopeTest extends TestCase
{
    public function testGroupsOperationsFromSameDeviceAndTenant(): void
    {
        $tenantId = Uuid::v7();
        $deviceId = Uuid::v7();

        $operation = $this->operation(
            $tenantId,
            $deviceId
        );

        $cursor = SyncCursor::initial(
            $tenantId,
            $deviceId
        );

        $envelope = new SyncEnvelope(
            Uuid::v7(),
            $tenantId,
            $deviceId,
            [$operation],
            $cursor,
            new \DateTimeImmutable()
        );

        self::assertSame(
            1,
            $envelope->operationCount()
        );

        self::assertSame(
            SyncEnvelope::PROTOCOL_VERSION,
            $envelope->jsonSerialize()['protocolVersion']
        );

        json_encode(
            $envelope,
            JSON_THROW_ON_ERROR
        );
    }

    public function testRejectsEmptyEnvelope(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        new SyncEnvelope(
            Uuid::v7(),
            Uuid::v7(),
            Uuid::v7(),
            [],
            null,
            new \DateTimeImmutable()
        );
    }

    public function testRejectsCrossTenantOperation(): void
    {
        $deviceId = Uuid::v7();

        $this->expectException(
            \InvalidArgumentException::class
        );

        new SyncEnvelope(
            Uuid::v7(),
            Uuid::v7(),
            $deviceId,
            [
                $this->operation(
                    Uuid::v7(),
                    $deviceId
                ),
            ],
            null,
            new \DateTimeImmutable()
        );
    }

    public function testRejectsDuplicatedOperationId(): void
    {
        $tenantId = Uuid::v7();
        $deviceId = Uuid::v7();

        $operation = $this->operation(
            $tenantId,
            $deviceId
        );

        $this->expectException(
            \InvalidArgumentException::class
        );

        new SyncEnvelope(
            Uuid::v7(),
            $tenantId,
            $deviceId,
            [
                $operation,
                $operation,
            ],
            null,
            new \DateTimeImmutable()
        );
    }

    private function operation(
        Uuid $tenantId,
        Uuid $deviceId
    ): SyncOperation {
        return new SyncOperation(
            Uuid::v7(),
            $tenantId,
            $deviceId,
            SyncEntityType::EVIDENCE,
            Uuid::v7(),
            SyncOperationType::CREATE,
            0,
            [
                'title' => 'Evidencia offline',
            ],
            new \DateTimeImmutable()
        );
    }
}
