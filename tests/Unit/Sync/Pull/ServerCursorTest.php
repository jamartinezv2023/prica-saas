<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync\Pull;

use App\Sync\Domain\Pull\ServerCursor;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ServerCursorTest extends TestCase
{
    public function testInitialCursorStartsAtZero(): void
    {
        $tenantId = Uuid::v7();

        $cursor = ServerCursor::initial(
            $tenantId
        );

        self::assertTrue(
            $cursor->tenantId()->equals(
                $tenantId
            )
        );

        self::assertSame(
            0,
            $cursor->position()
        );

        self::assertTrue(
            $cursor->isInitial()
        );
    }

    public function testRejectsNegativePosition(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        new ServerCursor(
            Uuid::v7(),
            -1
        );
    }
}
