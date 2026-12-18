<?php

declare(strict_types=1);

namespace App\Academic\Infrastructure\Persistence\Doctrine\Entity;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Campus;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'school_shifts')]
#[ORM\UniqueConstraint(
    name: 'uq_school_shift_tenant_campus_code',
    columns: ['tenant_id', 'campus_id', 'code']
)]
#[ORM\Index(
    name: 'idx_school_shift_tenant_campus_active',
    columns: ['tenant_id', 'campus_id', 'active']
)]
final class SchoolShift
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', referencedColumnName: 'id', nullable: false)]
    private Tenant $tenant;

    #[ORM\ManyToOne(targetEntity: Campus::class)]
    #[ORM\JoinColumn(name: 'campus_id', referencedColumnName: 'id', nullable: false)]
    private Campus $campus;

    #[Assert\NotBlank]
    #[Assert\Length(max: 30)]
    #[ORM\Column(length: 30)]
    private string $code;

    #[Assert\NotBlank]
    #[Assert\Length(max: 80)]
    #[ORM\Column(length: 80)]
    private string $name;

    #[ORM\Column(name: 'starts_at', type: 'time_immutable', nullable: true)]
    private ?\DateTimeImmutable $startsAt = null;

    #[ORM\Column(name: 'ends_at', type: 'time_immutable', nullable: true)]
    private ?\DateTimeImmutable $endsAt = null;

    #[ORM\Column(options: ['default' => true], columnDefinition: 'TINYINT(1) NOT NULL DEFAULT 1')]
    private bool $active = true;

    public function __construct(
        Tenant $tenant,
        Campus $campus,
        string $code,
        string $name,
        ?\DateTimeImmutable $startsAt = null,
        ?\DateTimeImmutable $endsAt = null
    ) {
        if (!$campus->tenant()->id()->equals($tenant->id())) {
            throw new \InvalidArgumentException(
                'La jornada y la sede deben pertenecer al mismo tenant.'
            );
        }

        self::assertTimes($startsAt, $endsAt);

        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->campus = $campus;
        $this->code = self::normalizeCode($code);
        $this->name = self::normalizeName($name);
        $this->startsAt = $startsAt;
        $this->endsAt = $endsAt;
    }

    public function id(): Uuid
    {
        return $this->id;
    }
    public function tenant(): Tenant
    {
        return $this->tenant;
    }
    public function campus(): Campus
    {
        return $this->campus;
    }
    public function code(): string
    {
        return $this->code;
    }
    public function name(): string
    {
        return $this->name;
    }
    public function startsAt(): ?\DateTimeImmutable
    {
        return $this->startsAt;
    }
    public function endsAt(): ?\DateTimeImmutable
    {
        return $this->endsAt;
    }
    public function isActive(): bool
    {
        return $this->active;
    }

    public function changeTimes(
        ?\DateTimeImmutable $startsAt,
        ?\DateTimeImmutable $endsAt
    ): void {
        self::assertTimes($startsAt, $endsAt);
        $this->startsAt = $startsAt;
        $this->endsAt = $endsAt;
    }

    public function rename(string $name): void
    {
        $this->name = self::normalizeName($name);
    }

    public function changeCode(string $code): void
    {
        $this->code = self::normalizeCode($code);
    }

    public function activate(): void
    {
        $this->active = true;
    }
    public function deactivate(): void
    {
        $this->active = false;
    }

    private static function assertTimes(
        ?\DateTimeImmutable $startsAt,
        ?\DateTimeImmutable $endsAt
    ): void {
        if (null !== $startsAt && null !== $endsAt && $endsAt <= $startsAt) {
            throw new \InvalidArgumentException(
                'La hora final de la jornada debe ser posterior a la inicial.'
            );
        }
    }

    private static function normalizeCode(string $code): string
    {
        $code = strtoupper(trim($code));

        if ('' === $code || mb_strlen($code) > 30) {
            throw new \InvalidArgumentException(
                'El código de la jornada debe tener entre 1 y 30 caracteres.'
            );
        }

        return $code;
    }

    private static function normalizeName(string $name): string
    {
        $name = trim($name);

        if ('' === $name || mb_strlen($name) > 80) {
            throw new \InvalidArgumentException(
                'El nombre de la jornada debe tener entre 1 y 80 caracteres.'
            );
        }

        return $name;
    }
}
