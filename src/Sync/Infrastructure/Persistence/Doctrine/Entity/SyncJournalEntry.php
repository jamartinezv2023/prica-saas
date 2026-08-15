<?php

declare(strict_types=1);

namespace App\Sync\Infrastructure\Persistence\Doctrine\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'sync_journal')]
#[ORM\Index(
    name: 'idx_sync_tenant_device_processed',
    columns: ['tenant_id', 'device_id', 'processed_at']
)]
#[ORM\Index(
    name: 'idx_sync_tenant_entity',
    columns: ['tenant_id', 'entity_type', 'entity_id']
)]
#[ORM\Index(
    name: 'idx_sync_tenant_processed',
    columns: ['tenant_id', 'processed_at']
)]
#[ORM\Index(
    name: 'idx_sync_tenant_server_sequence',
    columns: ['tenant_id', 'server_sequence']
)]
#[ORM\UniqueConstraint(
    name: 'uq_sync_server_sequence',
    columns: ['server_sequence']
)]
final class SyncJournalEntry
{
    #[ORM\Id]
    #[ORM\Column(
        name: 'operation_id',
        type: 'uuid'
    )]
    private Uuid $operationId;

    #[ORM\Column(
        name: 'server_sequence',
        type: 'bigint'
    )]
    private ?int $serverSequence = null;

    #[ORM\Column(
        name: 'tenant_id',
        type: 'uuid'
    )]
    private Uuid $tenantId;

    #[ORM\Column(
        name: 'device_id',
        type: 'uuid'
    )]
    private Uuid $deviceId;

    /**
     * @var non-empty-string
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    #[ORM\Column(
        name: 'entity_type',
        length: 100
    )]
    private string $entityType;

    #[ORM\Column(
        name: 'entity_id',
        type: 'uuid'
    )]
    private Uuid $entityId;

    /**
     * @var non-empty-string
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 30)]
    #[ORM\Column(
        name: 'operation_type',
        length: 30
    )]
    private string $operationType;

    #[ORM\Column(
        name: 'base_version',
        type: 'integer',
        options: ['unsigned' => true]
    )]
    private int $baseVersion;

    /**
     * @var non-empty-string
     */
    #[Assert\Regex(
        pattern: '/^[a-f0-9]{64}$/',
        message: 'El fingerprint debe ser SHA-256 hexadecimal.'
    )]
    #[ORM\Column(
        length: 64,
        options: ['fixed' => true],
        columnDefinition: 'CHAR(64) NOT NULL'
    )]
    private string $fingerprint;

    /**
     * @var non-empty-string
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 30)]
    #[ORM\Column(length: 30)]
    private string $decision;

    #[Assert\Length(max: 50)]
    #[ORM\Column(
        name: 'rejection_reason',
        length: 50,
        nullable: true
    )]
    private ?string $rejectionReason;

    #[ORM\Column(
        name: 'server_version',
        type: 'integer',
        nullable: true,
        options: ['unsigned' => true]
    )]
    private ?int $serverVersion;

    /**
     * @var array<string, mixed>
     */
    #[ORM\Column(type: 'json')]
    private array $payload;

    #[ORM\Column(
        name: 'occurred_at',
        type: 'datetime_immutable'
    )]
    private \DateTimeImmutable $occurredAt;

    #[ORM\Column(
        name: 'processed_at',
        type: 'datetime_immutable',
        options: ['default' => 'CURRENT_TIMESTAMP']
    )]
    private \DateTimeImmutable $processedAt;

    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        Uuid $operationId,
        Uuid $tenantId,
        Uuid $deviceId,
        string $entityType,
        Uuid $entityId,
        string $operationType,
        int $baseVersion,
        string $fingerprint,
        string $decision,
        array $payload,
        \DateTimeImmutable $occurredAt,
        ?string $rejectionReason = null,
        ?int $serverVersion = null,
        ?\DateTimeImmutable $processedAt = null
    ) {
        if ($baseVersion < 0) {
            throw new \InvalidArgumentException(
                'La versión base no puede ser negativa.'
            );
        }

        if (null !== $serverVersion && $serverVersion < 0) {
            throw new \InvalidArgumentException(
                'La versión del servidor no puede ser negativa.'
            );
        }

        $this->operationId = $operationId;
        $this->tenantId = $tenantId;
        $this->deviceId = $deviceId;
        $this->entityType = self::requireText(
            $entityType,
            100,
            'El tipo de entidad'
        );
        $this->entityId = $entityId;
        $this->operationType = self::requireText(
            $operationType,
            30,
            'El tipo de operación'
        );
        $this->baseVersion = $baseVersion;
        $this->fingerprint = self::normalizeFingerprint(
            $fingerprint
        );
        $this->decision = self::requireText(
            $decision,
            30,
            'La decisión'
        );
        $this->rejectionReason = self::optionalText(
            $rejectionReason,
            50,
            'La razón de rechazo'
        );
        $this->serverVersion = $serverVersion;
        $this->payload = $payload;
        $this->occurredAt = $occurredAt;
        $this->processedAt = $processedAt
            ?? new \DateTimeImmutable();
    }

    public function operationId(): Uuid
    {
        return $this->operationId;
    }

    public function tenantId(): Uuid
    {
        return $this->tenantId;
    }

    public function serverSequence(): ?int
    {
        return $this->serverSequence;
    }

    public function assignServerSequence(
        int $serverSequence
    ): void {
        if ($serverSequence <= 0) {
            throw new \InvalidArgumentException(
                'La secuencia servidor debe ser positiva.'
            );
        }

        if (null !== $this->serverSequence) {
            throw new \LogicException(
                'La secuencia servidor ya fue asignada.'
            );
        }

        $this->serverSequence = $serverSequence;
    }


    public function deviceId(): Uuid
    {
        return $this->deviceId;
    }

    /**
     * @return non-empty-string
     */
    public function entityType(): string
    {
        return $this->entityType;
    }

    public function entityId(): Uuid
    {
        return $this->entityId;
    }

    /**
     * @return non-empty-string
     */
    public function operationType(): string
    {
        return $this->operationType;
    }

    public function baseVersion(): int
    {
        return $this->baseVersion;
    }

    /**
     * @return non-empty-string
     */
    public function fingerprint(): string
    {
        return $this->fingerprint;
    }

    /**
     * @return non-empty-string
     */
    public function decision(): string
    {
        return $this->decision;
    }

    public function rejectionReason(): ?string
    {
        return $this->rejectionReason;
    }

    public function serverVersion(): ?int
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

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function processedAt(): \DateTimeImmutable
    {
        return $this->processedAt;
    }

    /**
     * @return non-empty-string
     */
    private static function requireText(
        string $value,
        int $maximumLength,
        string $field
    ): string {
        $value = trim($value);

        if ('' === $value) {
            throw new \InvalidArgumentException(
                sprintf('%s no puede estar vacío.', $field)
            );
        }

        if (mb_strlen($value) > $maximumLength) {
            throw new \InvalidArgumentException(
                sprintf(
                    '%s no puede superar %d caracteres.',
                    $field,
                    $maximumLength
                )
            );
        }

        return $value;
    }

    private static function optionalText(
        ?string $value,
        int $maximumLength,
        string $field
    ): ?string {
        if (null === $value) {
            return null;
        }

        $value = trim($value);

        if ('' === $value) {
            return null;
        }

        if (mb_strlen($value) > $maximumLength) {
            throw new \InvalidArgumentException(
                sprintf(
                    '%s no puede superar %d caracteres.',
                    $field,
                    $maximumLength
                )
            );
        }

        return $value;
    }

    /**
     * @return non-empty-string
     */
    private static function normalizeFingerprint(
        string $fingerprint
    ): string {
        $fingerprint = mb_strtolower(trim($fingerprint));

        if (
            1 !== preg_match(
                '/^[a-f0-9]{64}$/',
                $fingerprint
            )
        ) {
            throw new \InvalidArgumentException(
                'El fingerprint debe ser SHA-256 hexadecimal.'
            );
        }

        return $fingerprint;
    }
}
