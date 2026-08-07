<?php

declare(strict_types=1);

namespace App\Sync\Domain\Contract;

use Symfony\Component\Uid\Uuid;

final readonly class SyncEnvelope implements \JsonSerializable
{
    public const PROTOCOL_VERSION = 1;

    /**
     * @var list<SyncOperation>
     */
    private array $operations;

    /**
     * @param list<SyncOperation> $operations
     */
    public function __construct(
        private Uuid $envelopeId,
        private Uuid $tenantId,
        private Uuid $deviceId,
        array $operations,
        private ?SyncCursor $clientCursor,
        private \DateTimeImmutable $createdAt
    ) {
        if ([] === $operations) {
            throw new \InvalidArgumentException(
                'Un sobre de sincronización debe contener operaciones.'
            );
        }

        if (!array_is_list($operations)) {
            throw new \InvalidArgumentException(
                'Las operaciones deben formar una lista.'
            );
        }

        $seenOperationIds = [];

        foreach ($operations as $operation) {
            if (!$operation->tenantId()->equals($this->tenantId)) {
                throw new \InvalidArgumentException(
                    'Todas las operaciones deben pertenecer al mismo tenant.'
                );
            }

            if (!$operation->deviceId()->equals($this->deviceId)) {
                throw new \InvalidArgumentException(
                    'Todas las operaciones deben proceder del mismo dispositivo.'
                );
            }

            $operationId = $operation
                ->operationId()
                ->toRfc4122();

            if (isset($seenOperationIds[$operationId])) {
                throw new \InvalidArgumentException(
                    'El sobre contiene una operationId duplicada.'
                );
            }

            $seenOperationIds[$operationId] = true;
        }

        if (null !== $this->clientCursor) {
            if (!$this->clientCursor->tenantId()->equals($this->tenantId)) {
                throw new \InvalidArgumentException(
                    'El cursor pertenece a otro tenant.'
                );
            }

            if (!$this->clientCursor->deviceId()->equals($this->deviceId)) {
                throw new \InvalidArgumentException(
                    'El cursor pertenece a otro dispositivo.'
                );
            }
        }

        $this->operations = $operations;
    }

    public function envelopeId(): Uuid
    {
        return $this->envelopeId;
    }

    public function tenantId(): Uuid
    {
        return $this->tenantId;
    }

    public function deviceId(): Uuid
    {
        return $this->deviceId;
    }

    /**
     * @return list<SyncOperation>
     */
    public function operations(): array
    {
        return $this->operations;
    }

    public function clientCursor(): ?SyncCursor
    {
        return $this->clientCursor;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function operationCount(): int
    {
        return count(
            $this->operations
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'protocolVersion' => self::PROTOCOL_VERSION,
            'envelopeId' => $this->envelopeId->toRfc4122(),
            'tenantId' => $this->tenantId->toRfc4122(),
            'deviceId' => $this->deviceId->toRfc4122(),
            'clientCursor' => $this->clientCursor?->jsonSerialize(),
            'createdAt' => $this->createdAt
                ->setTimezone(
                    new \DateTimeZone('UTC')
                )
                ->format('Y-m-d\TH:i:s.u\Z'),
            'operations' => array_map(
                static fn(SyncOperation $operation): array =>
                    $operation->jsonSerialize(),
                $this->operations
            ),
        ];
    }
}
