<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync\Application\Cursor;

use App\Sync\Application\Cursor\PreserveClientCursorPolicy;
use App\Sync\Domain\Contract\SyncCursor;
use App\Sync\Domain\Contract\SyncEnvelope;
use App\Sync\Domain\Contract\SyncOperation;
use App\Sync\Domain\ValueObject\SyncEntityType;
use App\Sync\Domain\ValueObject\SyncOperationType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class PreserveClientCursorPolicyTest extends TestCase
{
    public function testPreservesExistingClientCursor(): void
    {
        $tenantId = Uuid::v7();
        $deviceId = Uuid::v7();

        $clientCursor = new SyncCursor(
            $tenantId,
            $deviceId,
            'cursor-v1:existing',
            new \DateTimeImmutable(
                '2026-08-12T12:00:00-05:00'
            )
        );

        $envelope = $this->envelope(
            $tenantId,
            $deviceId,
            $clientCursor
        );

        $cursor = (
            new PreserveClientCursorPolicy()
        )->cursorFor($envelope);

        self::assertSame(
            'cursor-v1:existing',
            $cursor->token()
        );

        self::assertTrue(
            $cursor
                ->tenantId()
                ->equals($tenantId)
        );

        self::assertTrue(
            $cursor
                ->deviceId()
                ->equals($deviceId)
        );
    }

    public function testCreatesInitialCursorWhenClientHasNone(): void
    {
        $tenantId = Uuid::v7();
        $deviceId = Uuid::v7();

        $envelope = $this->envelope(
            $tenantId,
            $deviceId,
            null
        );

        $cursor = (
            new PreserveClientCursorPolicy()
        )->cursorFor($envelope);

        self::assertTrue(
            $cursor->isInitial()
        );

        self::assertSame(
            'START',
            $cursor->token()
        );

        self::assertTrue(
            $cursor
                ->tenantId()
                ->equals($tenantId)
        );

        self::assertTrue(
            $cursor
                ->deviceId()
                ->equals($deviceId)
        );
    }

    private function envelope(
        Uuid $tenantId,
        Uuid $deviceId,
        ?SyncCursor $cursor
    ): SyncEnvelope {
        return new SyncEnvelope(
            envelopeId: Uuid::v7(),
            tenantId: $tenantId,
            deviceId: $deviceId,
            operations: [
                new SyncOperation(
                    operationId: Uuid::v7(),
                    tenantId: $tenantId,
                    deviceId: $deviceId,
                    entityType: SyncEntityType::EVIDENCE,
                    entityId: Uuid::v7(),
                    operationType: SyncOperationType::UPDATE,
                    baseVersion: 1,
                    payload: [
                        'title' => 'Evidencia offline',
                    ],
                    occurredAt: new \DateTimeImmutable(
                        '2026-08-12T12:30:00-05:00'
                    )
                ),
            ],
            clientCursor: $cursor,
            createdAt: new \DateTimeImmutable(
                '2026-08-12T13:00:00-05:00'
            )
        );
    }
}
