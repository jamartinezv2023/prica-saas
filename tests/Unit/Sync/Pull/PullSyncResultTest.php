<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync\Pull;

use App\Sync\Domain\Pull\PullSyncResult;
use App\Sync\Domain\Pull\ServerChange;
use App\Sync\Domain\Pull\ServerCursor;
use App\Sync\Domain\ValueObject\SyncEntityType;
use App\Sync\Domain\ValueObject\SyncOperationType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class PullSyncResultTest extends TestCase
{
    public function testAdvancesCursorToLastReturnedPosition(): void
    {
        $tenantId = Uuid::v7();

        $result = new PullSyncResult(
            new ServerCursor(
                $tenantId,
                10
            ),
            [
                $this->change(
                    $tenantId,
                    12
                ),
                $this->change(
                    $tenantId,
                    17
                ),
            ]
        );

        self::assertSame(
            2,
            $result->changeCount()
        );

        self::assertSame(
            17,
            $result->nextCursor()->position()
        );

        self::assertTrue(
            $result
                ->nextCursor()
                ->tenantId()
                ->equals($tenantId)
        );
    }

    public function testEmptyPullPreservesRequestedCursor(): void
    {
        $tenantId = Uuid::v7();

        $requestedCursor = new ServerCursor(
            $tenantId,
            41
        );

        $result = new PullSyncResult(
            $requestedCursor,
            []
        );

        self::assertSame(
            0,
            $result->changeCount()
        );

        self::assertSame(
            41,
            $result->nextCursor()->position()
        );

        self::assertTrue(
            $result
                ->nextCursor()
                ->tenantId()
                ->equals($tenantId)
        );
    }

    public function testRejectsChangeFromAnotherTenant(): void
    {
        $tenantId = Uuid::v7();

        $this->expectException(
            \InvalidArgumentException::class
        );

        new PullSyncResult(
            ServerCursor::initial(
                $tenantId
            ),
            [
                $this->change(
                    Uuid::v7(),
                    1
                ),
            ]
        );
    }

    public function testRejectsPositionNotAfterRequestedCursor(): void
    {
        $tenantId = Uuid::v7();

        $this->expectException(
            \InvalidArgumentException::class
        );

        new PullSyncResult(
            new ServerCursor(
                $tenantId,
                10
            ),
            [
                $this->change(
                    $tenantId,
                    10
                ),
            ]
        );
    }

    public function testRejectsDuplicatedPositions(): void
    {
        $tenantId = Uuid::v7();

        $this->expectException(
            \InvalidArgumentException::class
        );

        new PullSyncResult(
            ServerCursor::initial(
                $tenantId
            ),
            [
                $this->change(
                    $tenantId,
                    5
                ),
                $this->change(
                    $tenantId,
                    5
                ),
            ]
        );
    }

    public function testRejectsDescendingPositions(): void
    {
        $tenantId = Uuid::v7();

        $this->expectException(
            \InvalidArgumentException::class
        );

        new PullSyncResult(
            ServerCursor::initial(
                $tenantId
            ),
            [
                $this->change(
                    $tenantId,
                    9
                ),
                $this->change(
                    $tenantId,
                    7
                ),
            ]
        );
    }

    public function testSerializesChangesAndNextCursor(): void
    {
        $tenantId = Uuid::v7();

        $result = new PullSyncResult(
            ServerCursor::initial(
                $tenantId
            ),
            [
                $this->change(
                    $tenantId,
                    3
                ),
                $this->change(
                    $tenantId,
                    8
                ),
            ]
        );

        $serialized = $result->jsonSerialize();

        self::assertCount(
            2,
            $serialized['changes']
        );

        self::assertSame(
            8,
            $serialized['nextCursor']['position']
        );

        self::assertSame(
            $tenantId->toRfc4122(),
            $serialized['nextCursor']['tenantId']
        );
    }

    private function change(
        Uuid $tenantId,
        int $position
    ): ServerChange {
        return new ServerChange(
            position: $position,
            tenantId: $tenantId,
            operationId: Uuid::v7(),
            entityType: SyncEntityType::EVIDENCE,
            entityId: Uuid::v7(),
            operationType: SyncOperationType::UPDATE,
            serverVersion: $position,
            payload: [
                'position' => $position,
            ],
            processedAt: new \DateTimeImmutable()
        );
    }
}
