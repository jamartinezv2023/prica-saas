<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync\Application\Service;

use App\Sync\Application\Port\SyncChangeFeed;
use App\Sync\Application\Service\PullSyncService;
use App\Sync\Domain\Pull\PullSyncRequest;
use App\Sync\Domain\Pull\ServerChange;
use App\Sync\Domain\Pull\ServerCursor;
use App\Sync\Domain\ValueObject\SyncEntityType;
use App\Sync\Domain\ValueObject\SyncOperationType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class PullSyncServiceTest extends TestCase
{
    public function testPullDelegatesCursorAndLimitToChangeFeed(): void
    {
        $tenantId = Uuid::v7();

        $cursor = new ServerCursor(
            $tenantId,
            40
        );

        $change = $this->change(
            $tenantId,
            41
        );

        $feed = new class ($cursor, $change) implements SyncChangeFeed {
            public function __construct(
                private readonly ServerCursor $expectedCursor,
                private readonly ServerChange $change
            ) {}

            public function changesAfter(
                ServerCursor $cursor,
                int $limit
            ): array {
                TestCase::assertSame(
                    $this->expectedCursor,
                    $cursor
                );

                TestCase::assertSame(
                    100,
                    $limit
                );

                return [
                    $this->change,
                ];
            }
        };

        $service = new PullSyncService(
            $feed
        );

        $result = $service->pull(
            new PullSyncRequest(
                $tenantId,
                $cursor,
                100
            )
        );

        self::assertSame(
            1,
            $result->changeCount()
        );

        self::assertSame(
            41,
            $result->nextCursor()->position()
        );
    }

    public function testEmptyFeedPreservesRequestedCursor(): void
    {
        $tenantId = Uuid::v7();

        $cursor = new ServerCursor(
            $tenantId,
            73
        );

        $feed = new class implements SyncChangeFeed {
            public function changesAfter(
                ServerCursor $cursor,
                int $limit
            ): array {
                return [];
            }
        };

        $service = new PullSyncService(
            $feed
        );

        $result = $service->pull(
            new PullSyncRequest(
                $tenantId,
                $cursor,
                50
            )
        );

        self::assertSame(
            0,
            $result->changeCount()
        );

        self::assertSame(
            73,
            $result->nextCursor()->position()
        );

        self::assertTrue(
            $result
                ->nextCursor()
                ->tenantId()
                ->equals($tenantId)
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
            serverVersion: 2,
            payload: [
                'title' => 'Cambio servidor',
            ],
            processedAt: new \DateTimeImmutable()
        );
    }
}
