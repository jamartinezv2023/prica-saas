<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync\Pull;

use App\Sync\Domain\Pull\PullSyncRequest;
use App\Sync\Domain\Pull\ServerCursor;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class PullSyncRequestTest extends TestCase
{
    public function testAcceptsCursorFromSameTenant(): void
    {
        $tenantId = Uuid::v7();

        $request = new PullSyncRequest(
            $tenantId,
            new ServerCursor(
                $tenantId,
                25
            ),
            100
        );

        self::assertTrue(
            $request->tenantId()->equals(
                $tenantId
            )
        );

        self::assertSame(
            25,
            $request->cursor()->position()
        );

        self::assertSame(
            100,
            $request->limit()
        );
    }

    public function testRejectsCursorFromAnotherTenant(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        new PullSyncRequest(
            Uuid::v7(),
            ServerCursor::initial(
                Uuid::v7()
            ),
            100
        );
    }

    public function testRejectsNonPositiveLimit(): void
    {
        $tenantId = Uuid::v7();

        $this->expectException(
            \InvalidArgumentException::class
        );

        new PullSyncRequest(
            $tenantId,
            ServerCursor::initial(
                $tenantId
            ),
            0
        );
    }

    public function testAcceptsMaximumLimit(): void
    {
        $tenantId = Uuid::v7();

        $request = new PullSyncRequest(
            $tenantId,
            ServerCursor::initial(
                $tenantId
            ),
            500
        );

        self::assertSame(
            500,
            $request->limit()
        );
    }

    public function testRejectsLimitGreaterThanMaximum(): void
    {
        $tenantId = Uuid::v7();

        $this->expectException(
            \InvalidArgumentException::class
        );

        new PullSyncRequest(
            $tenantId,
            ServerCursor::initial(
                $tenantId
            ),
            501
        );
    }
}
