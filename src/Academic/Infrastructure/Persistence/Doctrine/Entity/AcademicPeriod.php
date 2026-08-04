<?php

declare(strict_types=1);

namespace App\Academic\Infrastructure\Persistence\Doctrine\Entity;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'academic_periods')]
#[ORM\UniqueConstraint(
    name: 'uq_period_year_number',
    columns: ['academic_year_id', 'number']
)]
#[ORM\Index(
    name: 'idx_period_tenant_status',
    columns: ['tenant_id', 'status']
)]
final class AcademicPeriod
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

    #[ORM\ManyToOne(targetEntity: AcademicYear::class)]
    #[ORM\JoinColumn(
        name: 'academic_year_id',
        referencedColumnName: 'id',
        nullable: false
    )]
    private AcademicYear $academicYear;

    #[Assert\Range(min: 1, max: 255)]
    #[ORM\Column(
        type: 'smallint',
        options: ['unsigned' => true],
        columnDefinition: 'TINYINT UNSIGNED NOT NULL'
    )]
    private int $number;

    /**
     * @var non-empty-string
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 80)]
    #[ORM\Column(length: 80)]
    private string $name;

    #[ORM\Column(
        name: 'starts_on',
        type: 'date_immutable'
    )]
    private \DateTimeImmutable $startsOn;

    #[ORM\Column(
        name: 'ends_on',
        type: 'date_immutable'
    )]
    private \DateTimeImmutable $endsOn;

    #[Assert\Choice(choices: self::ALLOWED_STATUSES)]
    #[ORM\Column(
        length: 20,
        columnDefinition: "ENUM('PLANNED','ACTIVE','CLOSED') " .
            "NOT NULL DEFAULT 'PLANNED'"
    )]
    private string $status = self::STATUS_PLANNED;

    public function __construct(
        Tenant $tenant,
        AcademicYear $academicYear,
        int $number,
        string $name,
        \DateTimeImmutable $startsOn,
        \DateTimeImmutable $endsOn
    ) {
        if (
            !$academicYear->tenant()->id()->equals(
                $tenant->id()
            )
        ) {
            throw new \InvalidArgumentException(
                'El periodo y el año académico deben pertenecer al mismo tenant.'
            );
        }

        self::assertNumber($number);
        self::assertDates($startsOn, $endsOn);

        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->academicYear = $academicYear;
        $this->number = $number;
        $this->name = self::normalizeName($name);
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

    public function academicYear(): AcademicYear
    {
        return $this->academicYear;
    }

    public function number(): int
    {
        return $this->number;
    }

    /**
     * @return non-empty-string
     */
    public function name(): string
    {
        return $this->name;
    }

    public function startsOn(): \DateTimeImmutable
    {
        return $this->startsOn;
    }

    public function endsOn(): \DateTimeImmutable
    {
        return $this->endsOn;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function rename(string $name): void
    {
        $this->name = self::normalizeName($name);
    }

    public function changeDates(
        \DateTimeImmutable $startsOn,
        \DateTimeImmutable $endsOn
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

    private static function assertNumber(int $number): void
    {
        if ($number < 1 || $number > 255) {
            throw new \InvalidArgumentException(
                'El número del periodo debe estar entre 1 y 255.'
            );
        }
    }

    private static function assertDates(
        \DateTimeImmutable $startsOn,
        \DateTimeImmutable $endsOn
    ): void {
        if ($endsOn < $startsOn) {
            throw new \InvalidArgumentException(
                'La fecha final del periodo no puede ser anterior a la inicial.'
            );
        }
    }

    /**
     * @return non-empty-string
     */
    private static function normalizeName(string $name): string
    {
        $name = trim($name);

        if ('' === $name) {
            throw new \InvalidArgumentException(
                'El nombre del periodo no puede estar vacío.'
            );
        }

        if (mb_strlen($name) > 80) {
            throw new \InvalidArgumentException(
                'El nombre del periodo no puede superar 80 caracteres.'
            );
        }

        return $name;
    }
}
