<?php

declare(strict_types=1);

namespace App\Sync\Infrastructure\Http;

use App\Shared\Application\Hateoas\HalResource;
use App\Shared\Domain\Tenant\TenantId;
use App\Shared\Infrastructure\Http\ApiResponse;
use App\Sync\Application\Security\SyncTenantAccessDenied;
use App\Sync\Application\Security\SyncTenantAccessPolicy;
use App\Sync\Application\Service\PullSyncService;
use App\Sync\Application\Service\SyncEnvelopeProcessor;
use App\Sync\Domain\Pull\PullSyncRequest;
use App\Sync\Domain\Pull\ServerCursor;
use App\Sync\Infrastructure\Http\Decoder\SyncEnvelopeDecoder;
use App\Sync\Infrastructure\Http\Mapper\SyncResultHalMapper;
use App\Sync\Infrastructure\Security\AuthenticatedSyncTenant;
use App\Sync\Infrastructure\Security\AuthenticatedSyncTenantUnavailable;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

final readonly class SyncController
{
    private const DEFAULT_PULL_LIMIT = 100;

    public function __construct(
        private SyncEnvelopeDecoder $decoder,
        private SyncEnvelopeProcessor $processor,
        private SyncResultHalMapper $resultMapper,
        private PullSyncService $pullService,
        private AuthenticatedSyncTenant $authenticatedTenant,
        private SyncTenantAccessPolicy $tenantAccessPolicy
    ) {
    }

    #[Route(
        '/api/v1/sync/push',
        name: 'api_v1_sync_push',
        methods: ['POST']
    )]
    public function push(Request $request): JsonResponse
    {
        try {
            $payload = json_decode(
                $request->getContent(),
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            if (!is_array($payload)) {
                throw new \InvalidArgumentException(
                    'El cuerpo de la solicitud debe ser un objeto JSON.'
                );
            }

            $envelope = $this->decoder->decode(
                $payload
            );

            $authenticatedTenantId = $this
                ->authenticatedTenant
                ->requireTenantId();

            $envelopeTenantId = new TenantId(
                $envelope
                    ->tenantId()
                    ->toRfc4122()
            );

            /*
             * El tenant solicitado por Push está contenido en el
             * propio envelope. La política existente conserva así
             * su contrato completo:
             *
             * authenticated tenant
             * requested tenant
             * envelope tenant
             */
            $this->tenantAccessPolicy->assertAuthorized(
                $authenticatedTenantId,
                $envelopeTenantId,
                $envelopeTenantId
            );

            $result = $this->processor->process(
                $envelope
            );

            return ApiResponse::hal(
                $this->resultMapper->map(
                    $result
                )
            );
        } catch (\JsonException) {
            return ApiResponse::problem(
                400,
                'Invalid JSON',
                'El cuerpo de la solicitud no contiene JSON válido.'
            );
        } catch (SyncTenantAccessDenied) {
            return ApiResponse::problem(
                403,
                'Forbidden',
                'La identidad autenticada no está autorizada '
                . 'para el tenant solicitado.'
            );
        } catch (AuthenticatedSyncTenantUnavailable) {
            return ApiResponse::problem(
                401,
                'Unauthorized',
                'No fue posible resolver una identidad '
                . 'institucional autenticada.'
            );
        } catch (\InvalidArgumentException $exception) {
            return ApiResponse::problem(
                400,
                'Invalid sync request',
                $exception->getMessage()
            );
        }
    }

    #[Route(
        '/api/v1/sync/pull',
        name: 'api_v1_sync_pull',
        methods: ['GET']
    )]
    public function pull(Request $request): JsonResponse
    {
        try {
            $tenantId = $this->requiredUuidQuery(
                $request,
                'tenantId'
            );

            $requestedTenantId = new TenantId(
                $tenantId->toRfc4122()
            );

            $authenticatedTenantId = $this
                ->authenticatedTenant
                ->requireTenantId();

            /*
             * Pull no transporta SyncEnvelope. Para reutilizar la
             * política de seguridad existente, el tenant solicitado
             * ocupa requestedTenantId y envelopeTenantId.
             */
            $this->tenantAccessPolicy->assertAuthorized(
                $authenticatedTenantId,
                $requestedTenantId,
                $requestedTenantId
            );

            $position = $this->nonNegativeIntQuery(
                $request,
                'cursor',
                0
            );

            $limit = $this->positiveIntQuery(
                $request,
                'limit',
                self::DEFAULT_PULL_LIMIT
            );

            $cursor = 0 === $position
                ? ServerCursor::initial($tenantId)
                : new ServerCursor(
                    $tenantId,
                    $position
                );

            $pullRequest = new PullSyncRequest(
                $tenantId,
                $cursor,
                $limit
            );

            $result = $this->pullService->pull(
                $pullRequest
            );

            $nextPosition = $result
                ->nextCursor()
                ->position();

            return ApiResponse::hal(
                new HalResource(
                    data: $result->jsonSerialize(),
                    links: [
                        'self' => [
                            'href' => $this->pullHref(
                                $tenantId,
                                $position,
                                $limit
                            ),
                        ],
                        'next' => [
                            'href' => $this->pullHref(
                                $tenantId,
                                $nextPosition,
                                $limit
                            ),
                        ],
                        'push' => [
                            'href' => '/api/v1/sync/push',
                        ],
                    ]
                )
            );
        } catch (SyncTenantAccessDenied) {
            return ApiResponse::problem(
                403,
                'Forbidden',
                'La identidad autenticada no está autorizada '
                . 'para el tenant solicitado.'
            );
        } catch (AuthenticatedSyncTenantUnavailable) {
            return ApiResponse::problem(
                401,
                'Unauthorized',
                'No fue posible resolver una identidad '
                . 'institucional autenticada.'
            );
        } catch (\InvalidArgumentException $exception) {
            return ApiResponse::problem(
                400,
                'Invalid sync request',
                $exception->getMessage()
            );
        }
    }

    private function requiredUuidQuery(
        Request $request,
        string $name
    ): Uuid {
        $value = trim(
            (string) $request->query->get(
                $name,
                ''
            )
        );

        if (
            '' === $value
            || !Uuid::isValid($value)
        ) {
            throw new \InvalidArgumentException(
                sprintf(
                    'El parámetro "%s" debe contener un UUID válido.',
                    $name
                )
            );
        }

        return Uuid::fromString(
            $value
        );
    }

    private function nonNegativeIntQuery(
        Request $request,
        string $name,
        int $default
    ): int {
        $raw = $request->query->get(
            $name
        );

        if (
            null === $raw
            || '' === trim((string) $raw)
        ) {
            return $default;
        }

        $value = filter_var(
            $raw,
            FILTER_VALIDATE_INT
        );

        if (
            false === $value
            || $value < 0
        ) {
            throw new \InvalidArgumentException(
                sprintf(
                    'El parámetro "%s" debe ser un entero no negativo.',
                    $name
                )
            );
        }

        return $value;
    }

    private function positiveIntQuery(
        Request $request,
        string $name,
        int $default
    ): int {
        $raw = $request->query->get(
            $name
        );

        if (
            null === $raw
            || '' === trim((string) $raw)
        ) {
            return $default;
        }

        $value = filter_var(
            $raw,
            FILTER_VALIDATE_INT
        );

        if (
            false === $value
            || $value <= 0
        ) {
            throw new \InvalidArgumentException(
                sprintf(
                    'El parámetro "%s" debe ser un entero positivo.',
                    $name
                )
            );
        }

        return $value;
    }

    private function pullHref(
        Uuid $tenantId,
        int $position,
        int $limit
    ): string {
        return sprintf(
            '/api/v1/sync/pull?tenantId=%s&cursor=%d&limit=%d',
            rawurlencode(
                $tenantId->toRfc4122()
            ),
            $position,
            $limit
        );
    }
}