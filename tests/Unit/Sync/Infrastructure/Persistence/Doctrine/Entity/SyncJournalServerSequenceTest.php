<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync\Infrastructure\Persistence\Doctrine\Entity;

use App\Sync\Infrastructure\Persistence\Doctrine\Entity\SyncJournalEntry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class SyncJournalServerSequenceTest extends TestCase
{
    public function testStartsWithoutServerSequence(): void
    {
        $entry = $this->entry();

        self::assertNull(
            $entry->serverSequence()
        );
    }

    public function testAssignsPositiveServerSequence(): void
    {
        $entry = $this->entry();

        $entry->assignServerSequence(
            42
        );

        self::assertSame(
            42,
            $entry->serverSequence()
        );
    }

    public function testRejectsNonPositiveServerSequence(): void
    {
        $entry = $this->entry();

        $this->expectException(
            \InvalidArgumentException::class
        );

        $entry->assignServerSequence(
            0
        );
    }

    public function testServerSequenceCanOnlyBeAssignedOnce(): void
    {
        $entry = $this->entry();

        $entry->assignServerSequence(
            10
        );

        $this->expectException(
            \LogicException::class
        );

        $entry->assignServerSequence(
            11
        );
    }

    private function entry(): SyncJournalEntry
    {
        return new SyncJournalEntry(
            operationId: Uuid::v7(),
            tenantId: Uuid::v7(),
            deviceId: Uuid::v7(),
            entityType: 'Evidence',
            entityId: Uuid::v7(),
            operationType: 'UPDATE',
            baseVersion: 1,
            fingerprint: hash(
                'sha256',
                'n6-server-sequence'
            ),
            decision: 'APPLY',
            payload: [
                'title' => 'N.6',
            ],
            occurredAt: new \DateTimeImmutable(
                '2026-08-13T09:00:00-05:00'
            ),
            serverVersion: 2
        );
    }
}
