<?php

declare(strict_types=1);

namespace App\Tenant\Infrastructure\Persistence\Doctrine\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'campuses')]
#[ORM\UniqueConstraint(
    name: 'uq_campus_tenant_name',
    columns: ['tenant_id', 'name']
)]
#[ORM\Index(
    name: 'fk_campus_institution',
    columns: ['institution_id']
)]
final class Campus
{
    public const TERRITORIAL_ZONE_URBAN = 'URBAN';
    public const TERRITORIAL_ZONE_RURAL = 'RURAL';
    public const TERRITORIAL_ZONE_UNSPECIFIED = 'UNSPECIFIED';

    public const TERRITORIAL_ZONES = [
        self::TERRITORIAL_ZONE_URBAN,
        self::TERRITORIAL_ZONE_RURAL,
        self::TERRITORIAL_ZONE_UNSPECIFIED,
    ];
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

    #[ORM\ManyToOne(targetEntity: Institution::class)]
    #[ORM\JoinColumn(
        name: 'institution_id',
        referencedColumnName: 'id',
        nullable: false
    )]
    private Institution $institution;

    /**
     * @var non-empty-string
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 160)]
    #[ORM\Column(length: 160)]
    private string $name;

    #[Assert\Length(max: 30)]
    #[ORM\Column(
        name: 'dane_code',
        length: 30,
        nullable: true
    )]
    private ?string $daneCode = null;

    #[Assert\Length(max: 220)]
    #[ORM\Column(length: 220, nullable: true)]
    private ?string $address = null;

    #[ORM\Column(
        name: 'territorial_zone',
        type: 'string',
        length: 16,
        options: ['default' => self::TERRITORIAL_ZONE_UNSPECIFIED]
    )]
    private string $territorialZone = self::TERRITORIAL_ZONE_UNSPECIFIED;
    #[ORM\Column(
        options: ['default' => true],
        columnDefinition: 'TINYINT(1) NOT NULL DEFAULT 1'
    )]
    private bool $active = true;

    public function __construct(
        Tenant $tenant,
        Institution $institution,
        string $name
    ) {
        $name = trim($name);

        if ('' === $name) {
            throw new \InvalidArgumentException(
                'El nombre de la sede no puede estar vacío.'
            );
        }

        if (!$institution->tenant()->id()->equals($tenant->id())) {
            throw new \InvalidArgumentException(
                'La institución y la sede deben pertenecer al mismo tenant.'
            );
        }

        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->institution = $institution;
        $this->name = $name;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function tenant(): Tenant
    {
        return $this->tenant;
    }

    public function institution(): Institution
    {
        return $this->institution;
    }

    /**
     * @return non-empty-string
     */
    public function name(): string
    {
        return $this->name;
    }

    public function daneCode(): ?string
    {
        return $this->daneCode;
    }
    public function territorialZone(): string
    {
        return $this->territorialZone;
    }

    public function address(): ?string
    {
        return $this->address;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function rename(string $name): void
    {
        $name = trim($name);

        if ('' === $name) {
            throw new \InvalidArgumentException(
                'El nombre de la sede no puede estar vacío.'
            );
        }

        $this->name = $name;
    }

    public function changeDaneCode(?string $daneCode): void
    {
        $this->daneCode = $this->normalizeNullable($daneCode);
    }
    public function changeTerritorialZone(string $territorialZone): void
    {
        $territorialZone = strtoupper(trim($territorialZone));

        if (!in_array($territorialZone, self::TERRITORIAL_ZONES, true)) {
            throw new \InvalidArgumentException('Zona territorial de sede no valida.');
        }

        $this->territorialZone = $territorialZone;
    }

    public function changeAddress(?string $address): void
    {
        $this->address = $this->normalizeNullable($address);
    }

    public function activate(): void
    {
        $this->active = true;
    }

    public function deactivate(): void
    {
        $this->active = false;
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
