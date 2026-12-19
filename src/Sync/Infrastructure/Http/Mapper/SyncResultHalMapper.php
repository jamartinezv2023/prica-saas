<?php

declare(strict_types=1);

namespace App\Sync\Infrastructure\Http\Mapper;

use App\Shared\Application\Hateoas\HalResource;
use App\Sync\Domain\Contract\SyncResult;

final readonly class SyncResultHalMapper
{
    public function map(
        SyncResult $result
    ): HalResource {
        return new HalResource(
            data: $result->jsonSerialize(),
            links: [
                'self' => [
                    'href' => '/api/v1/sync/push',
                ],
            ]
        );
    }
}
