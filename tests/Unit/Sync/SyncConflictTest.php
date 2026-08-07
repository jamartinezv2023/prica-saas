<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync;

use App\Sync\Domain\Contract\SyncConflict;
use App\Sync\Domain\ValueObject\SyncConflictType;
use App\Sync\Domain\ValueObject\SyncEntityType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class SyncConflictTest extends TestCase
{
    public function testRepresentsVersionConflict(): void
    {
        $conflict = new SyncConflict(
            Uuid::v7(),
            Uuid::v7(),
            Uuid::v7(),
            SyncEntityType::EVIDENCE,
            Uuid::v7(),
            SyncConflictType::VERSION_MISMATCH,
            3,
            5,
            [
                'field' => 'title',
            ],
            new \DateTimeImmutable()
        );

        self::assertSame(
            SyncConflictType::VERSION_MISMATCH,
            $conflict->type()
        );
        self::assertSame(
            3,
            $conflict->clientBaseVersion()
        );
        self::assertSame(
            5,
            $conflict->serverVersion()
        );

        json_encode(
            $conflict,
            JSON_THROW_ON_ERROR
        );
    }

    public function testRejectsNegativeClientVersion(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        new SyncConflict(
            Uuid::v7(),
            Uuid::v7(),
            Uuid::v7(),
            SyncEntityType::EVIDENCE,
            Uuid::v7(),
            SyncConflictType::VERSION_MISMATCH,
            -1,
            2,
            [],
            new \DateTimeImmutable()
        );
    }
}
