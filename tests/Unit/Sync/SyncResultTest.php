<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync;

use App\Sync\Domain\Contract\SyncConflict;
use App\Sync\Domain\Contract\SyncCursor;
use App\Sync\Domain\Contract\SyncResult;
use App\Sync\Domain\ValueObject\SyncConflictType;
use App\Sync\Domain\ValueObject\SyncEntityType;
use App\Sync\Domain\ValueObject\SyncStatus;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class SyncResultTest extends TestCase
{
    public function testReportsAcceptedPendingAndConflictedOperations(): void
    {
        $tenantId = Uuid::v7();
        $deviceId = Uuid::v7();

        $accepted = Uuid::v7();
        $pending = Uuid::v7();
        $conflicted = Uuid::v7();

        $conflict = new SyncConflict(
            Uuid::v7(),
            $conflicted,
            $tenantId,
            SyncEntityType::EVIDENCE,
            Uuid::v7(),
            SyncConflictType::VERSION_MISMATCH,
            2,
            3,
            [],
            new \DateTimeImmutable()
        );

        $result = new SyncResult(
            Uuid::v7(),
            new SyncCursor(
                $tenantId,
                $deviceId,
                'cursor:next',
                new \DateTimeImmutable()
            ),
            [
                $accepted->toRfc4122()
                    => SyncStatus::ACCEPTED,
                $pending->toRfc4122()
                    => SyncStatus::PENDING,
                $conflicted->toRfc4122()
                    => SyncStatus::CONFLICT,
            ],
            [$conflict],
            new \DateTimeImmutable()
        );

        self::assertSame(
            SyncStatus::ACCEPTED,
            $result->statusFor($accepted)
        );
        self::assertSame(
            SyncStatus::PENDING,
            $result->statusFor($pending)
        );
        self::assertSame(
            SyncStatus::CONFLICT,
            $result->statusFor($conflicted)
        );

        self::assertSame(
            1,
            $result->acceptedCount()
        );
        self::assertSame(
            1,
            $result->pendingCount()
        );
        self::assertSame(
            1,
            $result->conflictCount()
        );
        self::assertSame(
            0,
            $result->rejectedCount()
        );

        json_encode(
            $result,
            JSON_THROW_ON_ERROR
        );
    }

    public function testRejectsConflictWithoutConflictStatus(): void
    {
        $operationId = Uuid::v7();
        $tenantId = Uuid::v7();
        $deviceId = Uuid::v7();

        $conflict = new SyncConflict(
            Uuid::v7(),
            $operationId,
            $tenantId,
            SyncEntityType::EVIDENCE,
            Uuid::v7(),
            SyncConflictType::VERSION_MISMATCH,
            1,
            2,
            [],
            new \DateTimeImmutable()
        );

        $this->expectException(
            \InvalidArgumentException::class
        );

        new SyncResult(
            Uuid::v7(),
            SyncCursor::initial(
                $tenantId,
                $deviceId
            ),
            [
                $operationId->toRfc4122()
                    => SyncStatus::ACCEPTED,
            ],
            [$conflict],
            new \DateTimeImmutable()
        );
    }
}
