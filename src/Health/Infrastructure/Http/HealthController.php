<?php

declare(strict_types=1);

namespace App\Health\Infrastructure\Http;

use App\Shared\Application\Hateoas\HalResource;
use App\Shared\Infrastructure\Http\ApiResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class HealthController
{
    #[Route('/api/v1/health', name: 'api_v1_health', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        return ApiResponse::hal(new HalResource(
            [
                'status' => 'ok',
                'service' => 'prica-saas',
                'apiVersion' => 'v1',
                'time' => (new \DateTimeImmutable())->format(DATE_ATOM),
            ],
            [
                'self' => ['href' => '/api/v1/health'],
                'api-root' => ['href' => '/api/v1'],
                'documentation' => ['href' => '/api/docs'],
            ],
        ));
    }
}
