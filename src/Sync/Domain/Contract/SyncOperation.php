<?php

declare(strict_types=1);

namespace App\Sync\Domain\Contract;

use App\Sync\Domain\ValueObject\SyncEntityType;
use App\Sync\Domain\ValueObject\SyncOperationType;
use Symfony\Component\Uid\Uuid;

final readonly class SyncOperation implements \JsonSerializable
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        private Uuid $operationId,
        private Uuid $tenantId,
        private Uuid $deviceId,
        private SyncEntityType $entityType,
        private Uuid $entityId,
        private SyncOperationType $operationType,
        private int $baseVersion,
        private array $payload,
        private \DateTimeImmutable $occurredAt
    ) {
        if ($this->baseVersion < 0) {
            throw new \InvalidArgumentException(
                'La versión base no puede ser negativa.'
            );
        }

        if (
            [] === $this->payload
            && SyncOperationType::DELETE !== $this->operationType
        ) {
            throw new \InvalidArgumentException(
                'CREATE y UPDATE requieren un payload no vacío.'
            );
        }

        self::assertPortablePayload(
            $this->payload
        );
    }

    public function operationId(): Uuid
    {
        return $this->operationId;
    }

    public function tenantId(): Uuid
    {
        return $this->tenantId;
    }

    public function deviceId(): Uuid
    {
        return $this->deviceId;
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

    public function baseVersion(): int
    {
        return $this->baseVersion;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->payload;
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    /**
     * @return non-empty-string
     */
    public function idempotencyKey(): string
    {
        return $this->operationId->toRfc4122();
    }

    /**
     * @return non-empty-string
     */
    public function fingerprint(): string
    {
        $encoded = json_encode(
            $this->jsonSerialize(),
            JSON_THROW_ON_ERROR
            | JSON_UNESCAPED_SLASHES
            | JSON_UNESCAPED_UNICODE
            | JSON_PRESERVE_ZERO_FRACTION
        );

        return hash(
            'sha256',
            $encoded
        );
    }

    public function isCreation(): bool
    {
        return SyncOperationType::CREATE
            === $this->operationType;
    }

    public function isUpdate(): bool
    {
        return SyncOperationType::UPDATE
            === $this->operationType;
    }

    public function isDeletion(): bool
    {
        return SyncOperationType::DELETE
            === $this->operationType;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'operationId' => $this
                ->operationId
                ->toRfc4122(),
            'tenantId' => $this
                ->tenantId
                ->toRfc4122(),
            'deviceId' => $this
                ->deviceId
                ->toRfc4122(),
            'entityType' => $this
                ->entityType
                ->value,
            'entityId' => $this
                ->entityId
                ->toRfc4122(),
            'operationType' => $this
                ->operationType
                ->value,
            'baseVersion' => $this->baseVersion,
            'payload' => self::canonicalize(
                $this->payload
            ),
            'occurredAt' => self::formatTimestamp(
                $this->occurredAt
            ),
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function assertPortablePayload(
        array $payload
    ): void {
        foreach ($payload as $key => $value) {
            if ('' === trim($key)) {
                throw new \InvalidArgumentException(
                    'Las claves del payload no pueden estar vacías.'
                );
            }

            self::assertPortableValue(
                $value,
                $key
            );
        }
    }

    private static function assertPortableValue(
        mixed $value,
        string $path
    ): void {
        if (
            null === $value
            || is_bool($value)
            || is_int($value)
            || is_string($value)
        ) {
            return;
        }

        if (is_float($value)) {
            if (!is_finite($value)) {
                throw new \InvalidArgumentException(
                    sprintf(
                        'El valor "%s" no es un número JSON portable.',
                        $path
                    )
                );
            }

            return;
        }

        if (is_array($value)) {
            foreach ($value as $key => $nestedValue) {
                self::assertPortableValue(
                    $nestedValue,
                    sprintf(
                        '%s.%s',
                        $path,
                        (string) $key
                    )
                );
            }

            return;
        }

        throw new \InvalidArgumentException(
            sprintf(
                'El valor "%s" no es portable por JSON.',
                $path
            )
        );
    }

    private static function canonicalize(
        mixed $value
    ): mixed {
        if (!is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            $canonical = [];

            foreach ($value as $nestedValue) {
                $canonical[] = self::canonicalize(
                    $nestedValue
                );
            }

            return $canonical;
        }

        ksort(
            $value,
            SORT_STRING
        );

        foreach ($value as $key => $nestedValue) {
            $value[$key] = self::canonicalize(
                $nestedValue
            );
        }

        return $value;
    }

    /**
     * @return non-empty-string
     */
    private static function formatTimestamp(
        \DateTimeImmutable $timestamp
    ): string {
        $formatted = $timestamp
            ->setTimezone(
                new \DateTimeZone('UTC')
            )
            ->format('Y-m-d\TH:i:s.u\Z');

        if ('' === $formatted) {
            throw new \LogicException(
                'No fue posible serializar la fecha.'
            );
        }

        return $formatted;
    }
}
