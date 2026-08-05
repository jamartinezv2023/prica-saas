<?php

declare(strict_types=1);

namespace App\Evidence\Infrastructure\Persistence\Doctrine\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'audit_events')]
#[ORM\Index(
    name: 'idx_audit_tenant_date',
    columns: ['tenant_id', 'created_at']
)]
#[ORM\Index(
    name: 'idx_audit_user_date',
    columns: ['user_id', 'created_at']
)]
final class AuditEvent
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(
        type: 'bigint',
        options: ['unsigned' => true]
    )]
    private ?int $id = null;

    /*
     * Se conservan como valores UUID, no como asociaciones Doctrine,
     * porque la tabla física no define claves foráneas.
     */
    #[ORM\Column(
        name: 'tenant_id',
        type: 'uuid',
        nullable: true
    )]
    private ?Uuid $tenantId;

    #[ORM\Column(
        name: 'user_id',
        type: 'uuid',
        nullable: true
    )]
    private ?Uuid $userId;

    /**
     * @var non-empty-string
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    #[ORM\Column(name: 'event_code', length: 100)]
    private string $eventCode;

    #[Assert\Length(max: 100)]
    #[ORM\Column(
        name: 'resource_type',
        length: 100,
        nullable: true
    )]
    private ?string $resourceType;

    #[Assert\Length(max: 80)]
    #[ORM\Column(
        name: 'resource_id',
        length: 80,
        nullable: true
    )]
    private ?string $resourceId;

    /*
     * Dirección compactada mediante inet_pton().
     * Permite IPv4 e IPv6 dentro de VARBINARY(16).
     */
    #[ORM\Column(
        type: 'binary',
        length: 16,
        nullable: true,
        options: ['fixed' => false]
    )]
    private ?string $ip;

    #[Assert\Length(max: 255)]
    #[ORM\Column(
        name: 'user_agent',
        length: 255,
        nullable: true
    )]
    private ?string $userAgent;

    /**
     * @var array<string, mixed>|null
     */
    #[ORM\Column(
        type: 'json',
        nullable: true
    )]
    private ?array $details;

    #[ORM\Column(
        name: 'created_at',
        type: 'datetime_immutable',
        options: ['default' => 'CURRENT_TIMESTAMP']
    )]
    private \DateTimeImmutable $createdAt;

    /**
     * @param array<string, mixed>|null $details
     */
    public function __construct(
        string $eventCode,
        ?Uuid $tenantId = null,
        ?Uuid $userId = null,
        ?string $resourceType = null,
        ?string $resourceId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?array $details = null,
        ?\DateTimeImmutable $createdAt = null
    ) {
        $this->eventCode = self::requireText(
            $eventCode,
            100,
            'El código del evento'
        );
        $this->tenantId = $tenantId;
        $this->userId = $userId;
        $this->resourceType = self::optionalText(
            $resourceType,
            100,
            'El tipo de recurso'
        );
        $this->resourceId = self::optionalText(
            $resourceId,
            80,
            'El identificador del recurso'
        );
        $this->ip = self::packIp($ipAddress);
        $this->userAgent = self::optionalText(
            $userAgent,
            255,
            'El agente de usuario'
        );
        $this->details = $details;
        $this->createdAt = $createdAt
            ?? new \DateTimeImmutable();
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function tenantId(): ?Uuid
    {
        return $this->tenantId;
    }

    public function userId(): ?Uuid
    {
        return $this->userId;
    }

    /**
     * @return non-empty-string
     */
    public function eventCode(): string
    {
        return $this->eventCode;
    }

    public function resourceType(): ?string
    {
        return $this->resourceType;
    }

    public function resourceId(): ?string
    {
        return $this->resourceId;
    }

    public function ipAddress(): ?string
    {
        if (null === $this->ip) {
            return null;
        }

        $address = inet_ntop($this->ip);

        return false === $address
            ? null
            : $address;
    }

    public function userAgent(): ?string
    {
        return $this->userAgent;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function details(): ?array
    {
        return $this->details;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * @param array<string, mixed>|null $details
     */
    public function replaceDetails(?array $details): void
    {
        $this->details = $details;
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

    private static function packIp(
        ?string $ipAddress
    ): ?string {
        if (null === $ipAddress) {
            return null;
        }

        $ipAddress = trim($ipAddress);

        if ('' === $ipAddress) {
            return null;
        }

        $packed = inet_pton($ipAddress);

        if (false === $packed) {
            throw new \InvalidArgumentException(
                'La dirección IP no tiene un formato válido.'
            );
        }

        return $packed;
    }
}
