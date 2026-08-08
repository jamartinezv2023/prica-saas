<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync\Registry;

use App\Sync\Domain\Registry\InMemoryIdempotencyRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class InMemoryIdempotencyRegistryTest extends TestCase
{
    public function testRegistersAndRecoversFingerprint(): void
    {
        $registry =
            new InMemoryIdempotencyRegistry();

        $operationId = Uuid::v7();

        $registry->register(
            $operationId,
            'abc123'
        );

        self::assertSame(
            'abc123',
            $registry->fingerprintFor(
                $operationId
            )
        );

        self::assertSame(
            1,
            $registry->count()
        );
    }

    public function testSameFingerprintIsIdempotent(): void
    {
        $registry =
            new InMemoryIdempotencyRegistry();

        $operationId = Uuid::v7();

        $registry->register(
            $operationId,
            'abc123'
        );

        $registry->register(
            $operationId,
            'abc123'
        );

        self::assertSame(
            1,
            $registry->count()
        );
    }

    public function testRejectsDifferentFingerprintForSameOperation(): void
    {
        $registry =
            new InMemoryIdempotencyRegistry();

        $operationId = Uuid::v7();

        $registry->register(
            $operationId,
            'abc123'
        );

        $this->expectException(
            \LogicException::class
        );

        $registry->register(
            $operationId,
            'different'
        );
    }
}
