<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync\Infrastructure\Http\Mapper;

use App\Sync\Domain\Contract\SyncCursor;
use App\Sync\Domain\Contract\SyncResult;
use App\Sync\Domain\ValueObject\SyncStatus;
use App\Sync\Infrastructure\Http\Mapper\SyncResultHalMapper;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class SyncResultHalMapperTest extends TestCase
{
    public function testMapsSyncResultToHalResource(): void
    {
        $tenantId = Uuid::v7();
        $deviceId = Uuid::v7();
        $envelopeId = Uuid::v7();
        $operationId = Uuid::v7();

        $cursor = new SyncCursor(
            $tenantId,
            $deviceId,
            'cursor:next',
            new \DateTimeImmutable(
                '2026-08-17T20:00:00+00:00'
            )
        );

        $result = new SyncResult(
            $envelopeId,
            $cursor,
            [
                $operationId->toRfc4122()
                    => SyncStatus::ACCEPTED,
            ],
            [],
            new \DateTimeImmutable(
                '2026-08-17T20:00:01+00:00'
            )
        );

        $resource = (new SyncResultHalMapper())
            ->map($result)
            ->toArray();

        self::assertSame(
            $envelopeId->toRfc4122(),
            $resource['envelopeId']
        );

        self::assertSame(
            'ACCEPTED',
            $resource['operationStatuses'][
                $operationId->toRfc4122()
            ]
        );

        self::assertSame(
            'cursor:next',
            $resource['cursor']['token']
        );

        self::assertSame(
            [],
            $resource['conflicts']
        );

        self::assertSame(
            [
                'self' => [
                    'href' => '/api/v1/sync/push',
                ],
            ],
            $resource['_links']
        );
    }
}
