<?php

declare(strict_types=1);

namespace App\Sync\Domain\Pull;

use App\Sync\Domain\ValueObject\SyncEntityType;
use App\Sync\Domain\ValueObject\SyncOperationType;
use Symfony\Component\Uid\Uuid;

final readonly class ServerChange implements \JsonSerializable
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        private int $position,
        private Uuid $tenantId,
        private Uuid $operationId,
        private SyncEntityType $entityType,
        private Uuid $entityId,
        private SyncOperationType $operationType,
        private int $serverVersion,
        private array $payload,
        private \DateTimeImmutable $processedAt
    ) {
        if ($position <= 0) {
            throw new \InvalidArgumentException(
                'La posición de un cambio servidor debe ser positiva.'
            );
        }

        if ($serverVersion < 0) {
            throw new \InvalidArgumentException(
                'La versión servidor no puede ser negativa.'
            );
        }
    }

    public function position(): int
    {
        return $this->position;
    }

    public function tenantId(): Uuid
    {
        return $this->tenantId;
    }

    public function operationId(): Uuid
    {
        return $this->operationId;
    }

    public function entityType(): SyncEntityType
    {
        return $this->entityType;
    }

    public function entityId(): Uuid
    {
        return $this->entityId;
    }

    public function operationType(): SyncOperationType
    {
        return $this->operationType;
    }

    public function serverVersion(): int
    {
        return $this->serverVersion;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->payload;
    }

    public function processedAt(): \DateTimeImmutable
    {
        return $this->processedAt;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'position' => $this->position,
            'tenantId' => $this->tenantId->toRfc4122(),
            'operationId' => $this->operationId->toRfc4122(),
            'entityType' => $this->entityType->value,
            'entityId' => $this->entityId->toRfc4122(),
            'operationType' => $this->operationType->value,
            'serverVersion' => $this->serverVersion,
            'payload' => $this->payload,
            'processedAt' => $this->processedAt
                ->setTimezone(
                    new \DateTimeZone('UTC')
                )
                ->format('Y-m-d\TH:i:s.u\Z'),
        ];
    }
}
