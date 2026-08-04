<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use App\Shared\Application\Hateoas\HalResource;
use Symfony\Component\HttpFoundation\JsonResponse;

final class ApiResponse
{
    public static function hal(HalResource $resource, int $status = 200): JsonResponse
    {
        return new JsonResponse(
            $resource->toArray(),
            $status,
            ['Content-Type' => 'application/hal+json; charset=UTF-8'],
        );
    }

    /** @param array<string, mixed> $details */
    public static function problem(
        int $status,
        string $title,
        string $detail,
        array $details = [],
    ): JsonResponse {
        return new JsonResponse(
            array_merge([
                'type' => 'about:blank',
                'title' => $title,
                'status' => $status,
                'detail' => $detail,
            ], $details),
            $status,
            ['Content-Type' => 'application/problem+json; charset=UTF-8'],
        );
    }
}
