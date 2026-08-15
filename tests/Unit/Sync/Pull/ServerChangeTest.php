<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync\Pull;

use App\Sync\Domain\Pull\ServerChange;
use App\Sync\Domain\ValueObject\SyncEntityType;
use App\Sync\Domain\ValueObject\SyncOperationType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ServerChangeTest extends TestCase
{
    public function testRepresentsPortableServerChange(): void
    {
        $tenantId = Uuid::v7();
        $operationId = Uuid::v7();
        $entityId = Uuid::v7();

        $processedAt = new \DateTimeImmutable(
            '2026-08-13T01:00:00-05:00'
        );

        $change = new ServerChange(
            position: 12,
            tenantId: $tenantId,
            operationId: $operationId,
            entityType: SyncEntityType::EVIDENCE,
            entityId: $entityId,
            operationType: SyncOperationType::UPDATE,
            serverVersion: 7,
            payload: [
                'title' => 'Cambio servidor',
            ],
            processedAt: $processedAt
        );

        self::assertSame(
            12,
            $change->position()
        );

        self::assertTrue(
            $change
                ->tenantId()
                ->equals($tenantId)
        );

        self::assertTrue(
            $change
                ->operationId()
                ->equals($operationId)
        );

        self::assertSame(
            SyncEntityType::EVIDENCE,
            $change->entityType()
        );

        self::assertTrue(
            $change
                ->entityId()
                ->equals($entityId)
        );

        self::assertSame(
            SyncOperationType::UPDATE,
            $change->operationType()
        );

        self::assertSame(
            7,
            $change->serverVersion()
        );

        self::assertSame(
            [
                'title' => 'Cambio servidor',
            ],
            $change->payload()
        );

        self::assertSame(
            $processedAt,
            $change->processedAt()
        );
    }

    public function testRejectsNonPositivePosition(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->change(
            position: 0,
            serverVersion: 1
        );
    }

    public function testRejectsNegativeServerVersion(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->change(
            position: 1,
            serverVersion: -1
        );
    }

    public function testSerializesDeterministically(): void
    {
        $tenantId = Uuid::v7();
        $operationId = Uuid::v7();
        $entityId = Uuid::v7();

        $change = new ServerChange(
            position: 25,
            tenantId: $tenantId,
            operationId: $operationId,
            entityType: SyncEntityType::EVIDENCE,
            entityId: $entityId,
            operationType: SyncOperationType::UPDATE,
            serverVersion: 4,
            payload: [
                'title' => 'Evidencia sincronizada',
            ],
            processedAt: new \DateTimeImmutable(
                '2026-08-13T10:15:30-05:00'
            )
        );

        self::assertSame(
            [
                'position' => 25,
                'tenantId' => $tenantId->toRfc4122(),
                'operationId' => $operationId->toRfc4122(),
                'entityType' => 'EVIDENCE',
                'entityId' => $entityId->toRfc4122(),
                'operationType' => 'UPDATE',
                'serverVersion' => 4,
                'payload' => [
                    'title' => 'Evidencia sincronizada',
                ],
                'processedAt' => '2026-08-13T15:15:30.000000Z',
            ],
            $change->jsonSerialize()
        );
    }

    private function change(
        int $position,
        int $serverVersion
    ): ServerChange {
        return new ServerChange(
            position: $position,
            tenantId: Uuid::v7(),
            operationId: Uuid::v7(),
            entityType: SyncEntityType::EVIDENCE,
            entityId: Uuid::v7(),
            operationType: SyncOperationType::UPDATE,
            serverVersion: $serverVersion,
            payload: [],
            processedAt: new \DateTimeImmutable()
        );
    }
}
