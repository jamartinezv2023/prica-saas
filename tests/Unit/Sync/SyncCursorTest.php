<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync;

use App\Sync\Domain\Contract\SyncCursor;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class SyncCursorTest extends TestCase
{
    public function testCreatesOpaqueCursor(): void
    {
        $tenantId = Uuid::v7();
        $deviceId = Uuid::v7();

        $cursor = new SyncCursor(
            $tenantId,
            $deviceId,
            'cursor-v1:abc123',
            new \DateTimeImmutable()
        );

        self::assertTrue(
            $cursor->tenantId()->equals($tenantId)
        );
        self::assertTrue(
            $cursor->deviceId()->equals($deviceId)
        );
        self::assertSame(
            'cursor-v1:abc123',
            $cursor->token()
        );
        self::assertFalse(
            $cursor->isInitial()
        );

        json_encode(
            $cursor,
            JSON_THROW_ON_ERROR
        );
    }

    public function testCreatesInitialCursor(): void
    {
        $cursor = SyncCursor::initial(
            Uuid::v7(),
            Uuid::v7()
        );

        self::assertTrue(
            $cursor->isInitial()
        );
        self::assertSame(
            'START',
            $cursor->token()
        );
    }

    public function testRejectsEmptyToken(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        new SyncCursor(
            Uuid::v7(),
            Uuid::v7(),
            '   ',
            new \DateTimeImmutable()
        );
    }
}
