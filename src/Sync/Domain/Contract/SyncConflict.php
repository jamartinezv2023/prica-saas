<?php

declare(strict_types=1);

namespace App\Sync\Domain\Contract;

use App\Sync\Domain\ValueObject\SyncConflictType;
use App\Sync\Domain\ValueObject\SyncEntityType;
use Symfony\Component\Uid\Uuid;

final readonly class SyncConflict implements \JsonSerializable
{
    /**
     * @param array<string, mixed> $details
     */
    public function __construct(
        private Uuid $conflictId,
        private Uuid $operationId,
        private Uuid $tenantId,
        private SyncEntityType $entityType,
        private Uuid $entityId,
        private SyncConflictType $type,
        private int $clientBaseVersion,
        private ?int $serverVersion,
        private array $details,
        private \DateTimeImmutable $detectedAt
    ) {
        if ($this->clientBaseVersion < 0) {
            throw new \InvalidArgumentException(
                'La versión del cliente no puede ser negativa.'
            );
        }

        if (
            null !== $this->serverVersion
            && $this->serverVersion < 0
        ) {
            throw new \InvalidArgumentException(
                'La versión del servidor no puede ser negativa.'
            );
        }
    }

    public function conflictId(): Uuid
    {
        return $this->conflictId;
    }

    public function operationId(): Uuid
    {
        return $this->operationId;
    }

    public function tenantId(): Uuid
    {
        return $this->tenantId;
    }

    public function entityType(): SyncEntityType
    {
        return $this->entityType;
    }

    public function entityId(): Uuid
    {
        return $this->entityId;
    }

    public function type(): SyncConflictType
    {
        return $this->type;
    }

    public function clientBaseVersion(): int
    {
        return $this->clientBaseVersion;
    }

    public function serverVersion(): ?int
    {
        return $this->serverVersion;
    }

    /**
     * @return array<string, mixed>
     */
    public function details(): array
    {
        return $this->details;
    }

    public function detectedAt(): \DateTimeImmutable
    {
        return $this->detectedAt;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'conflictId' => $this->conflictId->toRfc4122(),
            'operationId' => $this->operationId->toRfc4122(),
            'tenantId' => $this->tenantId->toRfc4122(),
            'entityType' => $this->entityType->value,
            'entityId' => $this->entityId->toRfc4122(),
            'type' => $this->type->value,
            'clientBaseVersion' => $this->clientBaseVersion,
            'serverVersion' => $this->serverVersion,
            'details' => $this->details,
            'detectedAt' => $this->detectedAt
                ->setTimezone(
                    new \DateTimeZone('UTC')
                )
                ->format('Y-m-d\TH:i:s.u\Z'),
        ];
    }
}
