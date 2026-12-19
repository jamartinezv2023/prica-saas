<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync\Infrastructure\Http;

use App\Sync\Application\Security\SyncTenantAccessPolicy;
use App\Sync\Application\Service\PullSyncService;
use App\Sync\Application\Service\SyncEnvelopeProcessor;
use App\Sync\Infrastructure\Http\Decoder\SyncEnvelopeDecoder;
use App\Sync\Infrastructure\Http\Mapper\SyncResultHalMapper;
use App\Sync\Infrastructure\Http\SyncController;
use App\Sync\Infrastructure\Security\AuthenticatedSyncTenant;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class SyncControllerContractTest extends TestCase
{
    public function testPushRouteDeclaresPostContract(): void
    {
        $reflection = new \ReflectionMethod(
            SyncController::class,
            'push'
        );

        $attributes = $reflection->getAttributes(
            Route::class
        );

        self::assertCount(
            1,
            $attributes
        );

        // Read the declaration, independent of attribute internals across Symfony releases.
        $route = $attributes[0]->getArguments();

        self::assertSame(
            '/api/v1/sync/push',
            $route[0] ?? $route['path'] ?? null
        );

        self::assertSame(
            ['POST'],
            $route['methods'] ?? null
        );
    }

    public function testPullRouteDeclaresGetContract(): void
    {
        $reflection = new \ReflectionMethod(
            SyncController::class,
            'pull'
        );

        $attributes = $reflection->getAttributes(
            Route::class
        );

        self::assertCount(
            1,
            $attributes
        );

        // Read the declaration, independent of attribute internals across Symfony releases.
        $route = $attributes[0]->getArguments();

        self::assertSame(
            '/api/v1/sync/pull',
            $route[0] ?? $route['path'] ?? null
        );

        self::assertSame(
            ['GET'],
            $route['methods'] ?? null
        );
    }

    public function testPushRejectsMalformedJsonWithoutPersistence(): void
    {
        $controller = $this->controllerWithoutRuntimeSideEffects();

        $request = Request::create(
            '/api/v1/sync/push',
            'POST',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
            ],
            '{"protocolVersion":'
        );

        $response = $controller->push(
            $request
        );

        $this->assertProblemResponse(
            $response,
            400,
            'Invalid JSON'
        );
    }

    public function testPushRejectsJsonScalarWithoutPersistence(): void
    {
        $controller = $this->controllerWithoutRuntimeSideEffects();

        $request = Request::create(
            '/api/v1/sync/push',
            'POST',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
            ],
            '"not-an-object"'
        );

        $response = $controller->push(
            $request
        );

        $this->assertProblemResponse(
            $response,
            400,
            'Invalid sync request'
        );

        $payload = $this->decodeResponse(
            $response
        );

        self::assertSame(
            'El cuerpo de la solicitud debe ser un objeto JSON.',
            $payload['detail'] ?? null
        );
    }

    public function testPullRejectsMissingTenantIdWithoutPersistence(): void
    {
        $controller = $this->controllerWithoutRuntimeSideEffects();

        $request = Request::create(
            '/api/v1/sync/pull',
            'GET'
        );

        $response = $controller->pull(
            $request
        );

        $this->assertProblemResponse(
            $response,
            400,
            'Invalid sync request'
        );

        $payload = $this->decodeResponse(
            $response
        );

        self::assertSame(
            'El parámetro "tenantId" debe contener un UUID válido.',
            $payload['detail'] ?? null
        );
    }

    public function testPullRejectsMalformedTenantIdWithoutPersistence(): void
    {
        $controller = $this->controllerWithoutRuntimeSideEffects();

        $request = Request::create(
            '/api/v1/sync/pull',
            'GET',
            [
                'tenantId' => 'not-a-uuid',
            ]
        );

        $response = $controller->pull(
            $request
        );

        $this->assertProblemResponse(
            $response,
            400,
            'Invalid sync request'
        );

        $payload = $this->decodeResponse(
            $response
        );

        self::assertSame(
            'El parámetro "tenantId" debe contener un UUID válido.',
            $payload['detail'] ?? null
        );
    }

    private function controllerWithoutRuntimeSideEffects(): SyncController
    {
        /*
         * Las dependencias se crean sin ejecutar sus constructores.
         *
         * Estos escenarios terminan antes de invocar:
         *
         * - autenticación;
         * - autorización tenant;
         * - procesamiento Sync;
         * - change feed;
         * - persistencia.
         *
         * Si un escenario alcanzara accidentalmente una dependencia
         * con estado, el test fallaría antes de tocar una BD.
         */

        return new SyncController(
            $this->uninitialized(
                SyncEnvelopeDecoder::class
            ),
            $this->uninitialized(
                SyncEnvelopeProcessor::class
            ),
            $this->uninitialized(
                SyncResultHalMapper::class
            ),
            $this->uninitialized(
                PullSyncService::class
            ),
            $this->uninitialized(
                AuthenticatedSyncTenant::class
            ),
            $this->uninitialized(
                SyncTenantAccessPolicy::class
            )
        );
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function uninitialized(
        string $class
    ): object {
        $reflection = new ReflectionClass(
            $class
        );

        return $reflection->newInstanceWithoutConstructor();
    }

    private function assertProblemResponse(
        JsonResponse $response,
        int $status,
        string $title
    ): void {
        self::assertSame(
            $status,
            $response->getStatusCode()
        );

        /*
         * HTTP Content-Type puede contener parámetros.
         *
         * Ejemplo observado en Symfony:
         *
         * application/problem+json; charset=UTF-8
         *
         * El contrato que se prueba aquí es el media type.
         */

        $contentType = $response->headers->get(
            'Content-Type'
        );

        self::assertIsString(
            $contentType
        );

        $mediaType = strtolower(
            trim(
                explode(
                    ';',
                    $contentType,
                    2
                )[0]
            )
        );

        self::assertSame(
            'application/problem+json',
            $mediaType
        );

        $payload = $this->decodeResponse(
            $response
        );

        self::assertSame(
            'about:blank',
            $payload['type'] ?? null
        );

        self::assertSame(
            $title,
            $payload['title'] ?? null
        );

        self::assertSame(
            $status,
            $payload['status'] ?? null
        );

        self::assertArrayHasKey(
            'detail',
            $payload
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeResponse(
        JsonResponse $response
    ): array {
        $content = $response->getContent();

        self::assertIsString(
            $content
        );

        $payload = json_decode(
            $content,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        self::assertIsArray(
            $payload
        );

        return $payload;
    }
}
