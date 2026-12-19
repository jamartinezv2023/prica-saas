<?php

declare(strict_types=1);

namespace App\Tenant\Infrastructure\Persistence\Doctrine\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'institutions')]
#[ORM\UniqueConstraint(
    name: 'uq_institution_tenant_nit',
    columns: ['tenant_id', 'nit']
)]
#[ORM\Index(
    name: 'idx_institution_tenant',
    columns: ['tenant_id']
)]
final class Institution
{
    public const DEFAULT_TIME_ZONE = 'America/Bogota';

    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(
        name: 'tenant_id',
        referencedColumnName: 'id',
        nullable: false
    )]
    private Tenant $tenant;

    /**
     * @var non-empty-string
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 180)]
    #[ORM\Column(name: 'legal_name', length: 180)]
    private string $legalName;

    #[Assert\Length(max: 30)]
    #[ORM\Column(length: 30, nullable: true)]
    private ?string $nit = null;

    #[Assert\Length(max: 30)]
    #[ORM\Column(
        name: 'dane_code',
        length: 30,
        nullable: true
    )]
    private ?string $daneCode = null;

    #[Assert\Email]
    #[Assert\Length(max: 190)]
    #[ORM\Column(length: 190, nullable: true)]
    private ?string $email = null;

    #[Assert\Length(max: 30)]
    #[ORM\Column(length: 30, nullable: true)]
    private ?string $phone = null;

    #[Assert\Length(max: 220)]
    #[ORM\Column(length: 220, nullable: true)]
    private ?string $address = null;

    #[Assert\Length(max: 120)]
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $municipality = null;

    #[Assert\Length(max: 120)]
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $department = null;

    #[Assert\Length(max: 180)]
    #[ORM\Column(
        name: 'territorial_entity',
        length: 180,
        nullable: true
    )]
    private ?string $territorialEntity = null;

    #[ORM\Column(
        name: 'registry_status',
        length: 32,
        options: ['default' => 'UNVERIFIED']
    )]
    private string $registryStatus = 'UNVERIFIED';

    /**
     * @var array<string, mixed>
     */
    #[ORM\Column(name: 'source_metadata', type: 'json')]
    private array $sourceMetadata = [];
    #[Assert\NotBlank]
    #[Assert\Length(max: 60)]
    #[ORM\Column(
        name: 'time_zone',
        length: 60,
        options: ['default' => self::DEFAULT_TIME_ZONE]
    )]
    private string $timeZone = self::DEFAULT_TIME_ZONE;

    #[ORM\Column(
        name: 'created_at',
        type: 'datetime_immutable',
        options: ['default' => 'CURRENT_TIMESTAMP']
    )]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        Tenant $tenant,
        string $legalName
    ) {
        $legalName = trim($legalName);

        if ('' === $legalName) {
            throw new \InvalidArgumentException(
                'La razón social no puede estar vacía.'
            );
        }

        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->legalName = $legalName;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function tenant(): Tenant
    {
        return $this->tenant;
    }

    /**
     * @return non-empty-string
     */
    public function legalName(): string
    {
        return $this->legalName;
    }

    public function nit(): ?string
    {
        return $this->nit;
    }

    public function daneCode(): ?string
    {
        return $this->daneCode;
    }

    public function email(): ?string
    {
        return $this->email;
    }

    public function phone(): ?string
    {
        return $this->phone;
    }

    public function address(): ?string
    {
        return $this->address;
    }

    public function municipality(): ?string
    {
        return $this->municipality;
    }

    public function department(): ?string
    {
        return $this->department;
    }

    public function territorialEntity(): ?string
    {
        return $this->territorialEntity;
    }

    public function registryStatus(): string
    {
        return $this->registryStatus;
    }

    /**
     * @return array<string, mixed>
     */
    public function sourceMetadata(): array
    {
        return $this->sourceMetadata;
    }
    public function timeZone(): string
    {
        return $this->timeZone;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function rename(string $legalName): void
    {
        $legalName = trim($legalName);

        if ('' === $legalName) {
            throw new \InvalidArgumentException(
                'La razón social no puede estar vacía.'
            );
        }

        $this->legalName = $legalName;
    }

    public function changeIdentification(
        ?string $nit,
        ?string $daneCode
    ): void {
        $this->nit = $this->normalizeNullable($nit);
        $this->daneCode = $this->normalizeNullable($daneCode);
    }

    public function changeContact(
        ?string $email,
        ?string $phone
    ): void {
        $email = $this->normalizeNullable($email);

        if (
            null !== $email
            && false === filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {
            throw new \InvalidArgumentException(
                'El correo institucional no tiene un formato válido.'
            );
        }

        $this->email = null === $email
            ? null
            : mb_strtolower($email);

        $this->phone = $this->normalizeNullable($phone);
    }

    public function changeLocation(
        ?string $address,
        ?string $municipality,
        ?string $department
    ): void {
        $this->address = $this->normalizeNullable($address);
        $this->municipality = $this->normalizeNullable($municipality);
        $this->department = $this->normalizeNullable($department);
    }

    public function changeTerritorialEntity(
        ?string $territorialEntity
    ): void {
        $this->territorialEntity =
            $this->normalizeNullable($territorialEntity);
    }

    public function changeRegistryStatus(
        string $registryStatus
    ): void {
        $registryStatus = trim($registryStatus);

        if (!in_array(
            $registryStatus,
            ['UNVERIFIED', 'VERIFIED', 'REVIEW_REQUIRED'],
            true
        )) {
            throw new \InvalidArgumentException(
                'El estado registral suministrado no es válido.'
            );
        }

        $this->registryStatus = $registryStatus;
    }

    /**
     * @param array<string, mixed> $sourceMetadata
     */
    public function changeSourceMetadata(
        array $sourceMetadata
    ): void {
        $this->sourceMetadata = $sourceMetadata;
    }
    public function changeTimeZone(string $timeZone): void
    {
        $timeZone = trim($timeZone);

        if ('' === $timeZone) {
            throw new \InvalidArgumentException(
                'La zona horaria no puede estar vacía.'
            );
        }

        if (!in_array($timeZone, timezone_identifiers_list(), true)) {
            throw new \InvalidArgumentException(
                'La zona horaria suministrada no es válida.'
            );
        }

        $this->timeZone = $timeZone;
    }

    private function normalizeNullable(?string $value): ?string
    {
        if (null === $value) {
            return null;
        }

        $value = trim($value);

        return '' === $value ? null : $value;
    }
}
