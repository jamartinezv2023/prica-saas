<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync;

use App\Sync\Domain\Contract\SyncOperation;
use App\Sync\Domain\ValueObject\SyncEntityType;
use App\Sync\Domain\ValueObject\SyncOperationType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class SyncOperationTest extends TestCase
{
    public function testRepresentsPortableOfflineCreation(): void
    {
        $operationId = Uuid::v7();
        $tenantId = Uuid::v7();
        $deviceId = Uuid::v7();
        $entityId = Uuid::v7();

        $operation = new SyncOperation(
            operationId: $operationId,
            tenantId: $tenantId,
            deviceId: $deviceId,
            entityType: SyncEntityType::EVIDENCE,
            entityId: $entityId,
            operationType: SyncOperationType::CREATE,
            baseVersion: 0,
            payload: [
                'title' => 'Movimiento parabólico',
                'tags' => [
                    'fisica',
                    'grado-10',
                ],
            ],
            occurredAt: new \DateTimeImmutable(
                '2026-08-07T13:00:00-05:00'
            )
        );

        self::assertTrue(
            $operation->operationId()->equals($operationId)
        );
        self::assertTrue(
            $operation->tenantId()->equals($tenantId)
        );
        self::assertTrue(
            $operation->deviceId()->equals($deviceId)
        );
        self::assertTrue(
            $operation->entityId()->equals($entityId)
        );
        self::assertTrue(
            $operation->isCreation()
        );
        self::assertFalse(
            $operation->isUpdate()
        );
        self::assertFalse(
            $operation->isDeletion()
        );
        self::assertSame(
            $operationId->toRfc4122(),
            $operation->idempotencyKey()
        );

        json_encode(
            $operation,
            JSON_THROW_ON_ERROR
        );

        self::assertSame(
            64,
            strlen($operation->fingerprint())
        );
    }

    public function testFingerprintIsIndependentOfPayloadKeyOrder(): void
    {
        $operationId = Uuid::v7();
        $tenantId = Uuid::v7();
        $deviceId = Uuid::v7();
        $entityId = Uuid::v7();
        $occurredAt = new \DateTimeImmutable(
            '2026-08-07T13:00:00-05:00'
        );

        $first = new SyncOperation(
            $operationId,
            $tenantId,
            $deviceId,
            SyncEntityType::EVIDENCE,
            $entityId,
            SyncOperationType::UPDATE,
            2,
            [
                'title' => 'Física',
                'metadata' => [
                    'grade' => 10,
                    'period' => 1,
                ],
            ],
            $occurredAt
        );

        $second = new SyncOperation(
            $operationId,
            $tenantId,
            $deviceId,
            SyncEntityType::EVIDENCE,
            $entityId,
            SyncOperationType::UPDATE,
            2,
            [
                'metadata' => [
                    'period' => 1,
                    'grade' => 10,
                ],
                'title' => 'Física',
            ],
            $occurredAt
        );

        self::assertSame(
            $first->fingerprint(),
            $second->fingerprint()
        );
    }

    public function testRejectsNegativeBaseVersion(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->operation(
            SyncOperationType::UPDATE,
            -1,
            ['title' => 'Inválido']
        );
    }

    public function testRejectsEmptyCreatePayload(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->operation(
            SyncOperationType::CREATE,
            0,
            []
        );
    }

    public function testAllowsEmptyDeletePayload(): void
    {
        $operation = $this->operation(
            SyncOperationType::DELETE,
            4,
            []
        );

        self::assertTrue(
            $operation->isDeletion()
        );
    }

    public function testRejectsNonPortablePayload(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->operation(
            SyncOperationType::UPDATE,
            1,
            [
                'timestamp' => new \DateTimeImmutable(),
            ]
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function operation(
        SyncOperationType $type,
        int $baseVersion,
        array $payload
    ): SyncOperation {
        return new SyncOperation(
            operationId: Uuid::v7(),
            tenantId: Uuid::v7(),
            deviceId: Uuid::v7(),
            entityType: SyncEntityType::EVIDENCE,
            entityId: Uuid::v7(),
            operationType: $type,
            baseVersion: $baseVersion,
            payload: $payload,
            occurredAt: new \DateTimeImmutable()
        );
    }
}
