<?php

declare(strict_types=1);

namespace App\Academic\Infrastructure\Persistence\Doctrine\Entity;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'academic_years')]
#[ORM\UniqueConstraint(
    name: 'uq_year_tenant',
    columns: ['tenant_id', 'year']
)]
final class AcademicYear
{
    public const STATUS_PLANNED = 'PLANNED';
    public const STATUS_ACTIVE = 'ACTIVE';
    public const STATUS_CLOSED = 'CLOSED';

    /**
     * @var list<string>
     */
    private const ALLOWED_STATUSES = [
        self::STATUS_PLANNED,
        self::STATUS_ACTIVE,
        self::STATUS_CLOSED,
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

    #[Assert\Range(min: 1, max: 65535)]
    #[ORM\Column(
        type: 'smallint',
        options: ['unsigned' => true],
        columnDefinition: 'SMALLINT UNSIGNED NOT NULL'
    )]
    private int $year;

    #[Assert\Choice(choices: self::ALLOWED_STATUSES)]
    #[ORM\Column(
        length: 20,
        columnDefinition: "ENUM('PLANNED','ACTIVE','CLOSED') " .
            "NOT NULL DEFAULT 'PLANNED'"
    )]
    private string $status = self::STATUS_PLANNED;

    #[ORM\Column(
        name: 'starts_on',
        type: 'date_immutable',
        nullable: true
    )]
    private ?\DateTimeImmutable $startsOn = null;

    #[ORM\Column(
        name: 'ends_on',
        type: 'date_immutable',
        nullable: true
    )]
    private ?\DateTimeImmutable $endsOn = null;

    public function __construct(
        Tenant $tenant,
        int $year,
        ?\DateTimeImmutable $startsOn = null,
        ?\DateTimeImmutable $endsOn = null
    ) {
        self::assertYear($year);
        self::assertDates($startsOn, $endsOn);

        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->year = $year;
        $this->startsOn = $startsOn;
        $this->endsOn = $endsOn;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function tenant(): Tenant
    {
        return $this->tenant;
    }

    public function year(): int
    {
        return $this->year;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function startsOn(): ?\DateTimeImmutable
    {
        return $this->startsOn;
    }

    public function endsOn(): ?\DateTimeImmutable
    {
        return $this->endsOn;
    }

    public function changeDates(
        ?\DateTimeImmutable $startsOn,
        ?\DateTimeImmutable $endsOn
    ): void {
        self::assertDates($startsOn, $endsOn);

        $this->startsOn = $startsOn;
        $this->endsOn = $endsOn;
    }

    public function plan(): void
    {
        $this->status = self::STATUS_PLANNED;
    }

    public function activate(): void
    {
        $this->status = self::STATUS_ACTIVE;
    }

    public function close(): void
    {
        $this->status = self::STATUS_CLOSED;
    }

    public function isPlanned(): bool
    {
        return self::STATUS_PLANNED === $this->status;
    }

    public function isActive(): bool
    {
        return self::STATUS_ACTIVE === $this->status;
    }

    public function isClosed(): bool
    {
        return self::STATUS_CLOSED === $this->status;
    }

    private static function assertYear(int $year): void
    {
        if ($year < 1 || $year > 65535) {
            throw new \InvalidArgumentException(
                'El año académico debe estar entre 1 y 65535.'
            );
        }
    }

    private static function assertDates(
        ?\DateTimeImmutable $startsOn,
        ?\DateTimeImmutable $endsOn
    ): void {
        if (
            null !== $startsOn
            && null !== $endsOn
            && $endsOn < $startsOn
        ) {
            throw new \InvalidArgumentException(
                'La fecha final no puede ser anterior a la fecha inicial.'
            );
        }
    }
}
