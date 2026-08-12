<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync\Infrastructure\Persistence\Doctrine\Entity;

use App\Sync\Infrastructure\Persistence\Doctrine\Entity\SyncJournalEntry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class SyncJournalEntryTest extends TestCase
{
    public function testCreatesValidJournalEntry(): void
    {
        $operationId = Uuid::v7();
        $tenantId = Uuid::v7();
        $deviceId = Uuid::v7();
        $entityId = Uuid::v7();
        $occurredAt = new \DateTimeImmutable(
            '2026-08-08T00:00:00+00:00'
        );

        $entry = new SyncJournalEntry(
            operationId: $operationId,
            tenantId: $tenantId,
            deviceId: $deviceId,
            entityType: 'Evidence',
            entityId: $entityId,
            operationType: 'UPDATE',
            baseVersion: 7,
            fingerprint: str_repeat('a', 64),
            decision: 'ACCEPTED',
            payload: [
                'title' => 'Evidencia offline',
                'version' => 8,
            ],
            occurredAt: $occurredAt,
            serverVersion: 8
        );

        self::assertTrue(
            $operationId->equals($entry->operationId())
        );
        self::assertTrue(
            $tenantId->equals($entry->tenantId())
        );
        self::assertTrue(
            $deviceId->equals($entry->deviceId())
        );
        self::assertTrue(
            $entityId->equals($entry->entityId())
        );
        self::assertSame(
            'Evidence',
            $entry->entityType()
        );
        self::assertSame(
            'UPDATE',
            $entry->operationType()
        );
        self::assertSame(
            7,
            $entry->baseVersion()
        );
        self::assertSame(
            str_repeat('a', 64),
            $entry->fingerprint()
        );
        self::assertSame(
            'ACCEPTED',
            $entry->decision()
        );
        self::assertNull(
            $entry->rejectionReason()
        );
        self::assertSame(
            8,
            $entry->serverVersion()
        );
        self::assertSame(
            [
                'title' => 'Evidencia offline',
                'version' => 8,
            ],
            $entry->payload()
        );
        self::assertEquals(
            $occurredAt,
            $entry->occurredAt()
        );
    }

    public function testNormalizesFingerprint(): void
    {
        $entry = new SyncJournalEntry(
            Uuid::v7(),
            Uuid::v7(),
            Uuid::v7(),
            'Evidence',
            Uuid::v7(),
            'CREATE',
            0,
            strtoupper(str_repeat('b', 64)),
            'ACCEPTED',
            [],
            new \DateTimeImmutable()
        );

        self::assertSame(
            str_repeat('b', 64),
            $entry->fingerprint()
        );
    }

    public function testRejectsInvalidFingerprint(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        new SyncJournalEntry(
            Uuid::v7(),
            Uuid::v7(),
            Uuid::v7(),
            'Evidence',
            Uuid::v7(),
            'CREATE',
            0,
            'not-a-sha256',
            'ACCEPTED',
            [],
            new \DateTimeImmutable()
        );
    }

    public function testRejectsNegativeBaseVersion(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        new SyncJournalEntry(
            Uuid::v7(),
            Uuid::v7(),
            Uuid::v7(),
            'Evidence',
            Uuid::v7(),
            'UPDATE',
            -1,
            str_repeat('c', 64),
            'ACCEPTED',
            [],
            new \DateTimeImmutable()
        );
    }

    public function testRejectsNegativeServerVersion(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        new SyncJournalEntry(
            operationId: Uuid::v7(),
            tenantId: Uuid::v7(),
            deviceId: Uuid::v7(),
            entityType: 'Evidence',
            entityId: Uuid::v7(),
            operationType: 'UPDATE',
            baseVersion: 1,
            fingerprint: str_repeat('d', 64),
            decision: 'ACCEPTED',
            payload: [],
            occurredAt: new \DateTimeImmutable(),
            serverVersion: -1
        );
    }
}
