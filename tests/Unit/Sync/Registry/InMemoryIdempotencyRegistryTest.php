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

    public function testUnknownOperationHasNoFingerprint(): void
    {
        $registry = new InMemoryIdempotencyRegistry();

        self::assertNull($registry->fingerprintFor(Uuid::v7()));
        self::assertSame(0, $registry->count());
    }

    public function testBlankFingerprintDoesNotRegisterOperation(): void
    {
        $registry = new InMemoryIdempotencyRegistry();
        $operationId = Uuid::v7();

        try {
            $registry->register($operationId, '   ');
            self::fail('Blank fingerprint accepted.');
        } catch (\InvalidArgumentException) {
            self::assertNull($registry->fingerprintFor($operationId));
            self::assertSame(0, $registry->count());
        }
    }

    public function testConflictPreservesOriginalFingerprint(): void
    {
        $registry = new InMemoryIdempotencyRegistry();
        $operationId = Uuid::v7();
        $registry->register($operationId, 'original');

        try {
            $registry->register($operationId, 'conflict');
            self::fail('Conflicting fingerprint accepted.');
        } catch (\LogicException) {
            self::assertSame('original', $registry->fingerprintFor($operationId));
            self::assertSame(1, $registry->count());
        }
    }
}
