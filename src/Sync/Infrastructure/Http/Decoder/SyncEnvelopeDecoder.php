<?php

declare(strict_types=1);

namespace App\Sync\Infrastructure\Http\Decoder;

use App\Sync\Domain\Contract\SyncCursor;
use App\Sync\Domain\Contract\SyncEnvelope;
use App\Sync\Domain\Contract\SyncOperation;
use App\Sync\Domain\ValueObject\SyncEntityType;
use App\Sync\Domain\ValueObject\SyncOperationType;
use Symfony\Component\Uid\Uuid;

final class SyncEnvelopeDecoder
{
    /**
     * @param array<string, mixed> $payload
     */
    public function decode(array $payload): SyncEnvelope
    {
        $protocolVersion = $this->requiredInt(
            $payload,
            'protocolVersion'
        );

        if (SyncEnvelope::PROTOCOL_VERSION !== $protocolVersion) {
            throw new \InvalidArgumentException(
                sprintf(
                    'Versión de protocolo no soportada: %d.',
                    $protocolVersion
                )
            );
        }

        $envelopeId = $this->requiredUuid(
            $payload,
            'envelopeId'
        );

        $tenantId = $this->requiredUuid(
            $payload,
            'tenantId'
        );

        $deviceId = $this->requiredUuid(
            $payload,
            'deviceId'
        );

        $createdAt = $this->requiredDateTime(
            $payload,
            'createdAt'
        );

        $clientCursor = $this->decodeCursor(
            $payload['clientCursor'] ?? null
        );

        $operationsPayload = $payload['operations'] ?? null;

        if (!is_array($operationsPayload)) {
            throw new \InvalidArgumentException(
                'El campo "operations" debe ser una lista.'
            );
        }

        if (!array_is_list($operationsPayload)) {
            throw new \InvalidArgumentException(
                'El campo "operations" debe ser una lista.'
            );
        }

        $operations = [];

        foreach ($operationsPayload as $index => $operationPayload) {
            if (!is_array($operationPayload)) {
                throw new \InvalidArgumentException(
                    sprintf(
                        'La operación en posición %d debe ser un objeto.',
                        $index
                    )
                );
            }

            /** @var array<string, mixed> $operationPayload */
            $operations[] = $this->decodeOperation(
                $operationPayload
            );
        }

        return new SyncEnvelope(
            envelopeId: $envelopeId,
            tenantId: $tenantId,
            deviceId: $deviceId,
            operations: $operations,
            clientCursor: $clientCursor,
            createdAt: $createdAt
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function decodeOperation(
        array $payload
    ): SyncOperation {
        $entityTypeValue = $this->requiredString(
            $payload,
            'entityType'
        );

        $operationTypeValue = $this->requiredString(
            $payload,
            'operationType'
        );

        try {
            $entityType = SyncEntityType::from(
                $entityTypeValue
            );
        } catch (\ValueError) {
            throw new \InvalidArgumentException(
                sprintf(
                    'Tipo de entidad no soportado: %s.',
                    $entityTypeValue
                )
            );
        }

        try {
            $operationType = SyncOperationType::from(
                $operationTypeValue
            );
        } catch (\ValueError) {
            throw new \InvalidArgumentException(
                sprintf(
                    'Tipo de operación no soportado: %s.',
                    $operationTypeValue
                )
            );
        }

        $rawPayload = $payload['payload'] ?? null;

        if (!is_array($rawPayload)) {
            throw new \InvalidArgumentException(
                'El campo "payload" de una operación debe ser un objeto JSON.'
            );
        }

        /** @var array<string, mixed> $rawPayload */
        return new SyncOperation(
            operationId: $this->requiredUuid(
                $payload,
                'operationId'
            ),
            tenantId: $this->requiredUuid(
                $payload,
                'tenantId'
            ),
            deviceId: $this->requiredUuid(
                $payload,
                'deviceId'
            ),
            entityType: $entityType,
            entityId: $this->requiredUuid(
                $payload,
                'entityId'
            ),
            operationType: $operationType,
            baseVersion: $this->requiredInt(
                $payload,
                'baseVersion'
            ),
            payload: $rawPayload,
            occurredAt: $this->requiredDateTime(
                $payload,
                'occurredAt'
            )
        );
    }

    private function decodeCursor(
        mixed $payload
    ): ?SyncCursor {
        if (null === $payload) {
            return null;
        }

        if (!is_array($payload)) {
            throw new \InvalidArgumentException(
                'El campo "clientCursor" debe ser un objeto o null.'
            );
        }

        /** @var array<string, mixed> $payload */
        return new SyncCursor(
            tenantId: $this->requiredUuid(
                $payload,
                'tenantId'
            ),
            deviceId: $this->requiredUuid(
                $payload,
                'deviceId'
            ),
            token: $this->requiredString(
                $payload,
                'token'
            ),
            issuedAt: $this->requiredDateTime(
                $payload,
                'issuedAt'
            )
        );
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return non-empty-string
     */
    private function requiredString(
        array $payload,
        string $field
    ): string {
        $value = $payload[$field] ?? null;

        if (!is_string($value) || '' === trim($value)) {
            throw new \InvalidArgumentException(
                sprintf(
                    'El campo "%s" debe ser una cadena no vacía.',
                    $field
                )
            );
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function requiredInt(
        array $payload,
        string $field
    ): int {
        $value = $payload[$field] ?? null;

        if (!is_int($value)) {
            throw new \InvalidArgumentException(
                sprintf(
                    'El campo "%s" debe ser un entero.',
                    $field
                )
            );
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function requiredUuid(
        array $payload,
        string $field
    ): Uuid {
        $value = $this->requiredString(
            $payload,
            $field
        );

        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException(
                sprintf(
                    'El campo "%s" debe contener un UUID válido.',
                    $field
                )
            );
        }

        return Uuid::fromString(
            $value
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function requiredDateTime(
        array $payload,
        string $field
    ): \DateTimeImmutable {
        $value = $this->requiredString(
            $payload,
            $field
        );

        try {
            return new \DateTimeImmutable(
                $value
            );
        } catch (\Exception) {
            throw new \InvalidArgumentException(
                sprintf(
                    'El campo "%s" debe contener una fecha válida.',
                    $field
                )
            );
        }
    }
}
