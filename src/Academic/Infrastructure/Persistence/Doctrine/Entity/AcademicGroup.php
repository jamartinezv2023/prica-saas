<?php

declare(strict_types=1);

namespace App\Academic\Infrastructure\Persistence\Doctrine\Entity;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Campus;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'academic_groups')]
#[ORM\UniqueConstraint(
    name: 'uq_academic_group_tenant_year_shift_code',
    columns: ['tenant_id', 'academic_year_id', 'school_shift_id', 'code']
)]
#[ORM\Index(
    name: 'idx_academic_group_tenant_year_grade',
    columns: ['tenant_id', 'academic_year_id', 'academic_grade_id']
)]
#[ORM\Index(
    name: 'idx_academic_group_tenant_shift_active',
    columns: ['tenant_id', 'school_shift_id', 'active']
)]
final class AcademicGroup
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', referencedColumnName: 'id', nullable: false)]
    private Tenant $tenant;

    #[ORM\ManyToOne(targetEntity: AcademicYear::class)]
    #[ORM\JoinColumn(name: 'academic_year_id', referencedColumnName: 'id', nullable: false)]
    private AcademicYear $academicYear;

    #[ORM\ManyToOne(targetEntity: AcademicGrade::class)]
    #[ORM\JoinColumn(name: 'academic_grade_id', referencedColumnName: 'id', nullable: false)]
    private AcademicGrade $academicGrade;

    #[ORM\ManyToOne(targetEntity: SchoolShift::class)]
    #[ORM\JoinColumn(name: 'school_shift_id', referencedColumnName: 'id', nullable: false)]
    private SchoolShift $schoolShift;

    #[Assert\NotBlank]
    #[Assert\Length(max: 30)]
    #[ORM\Column(length: 30)]
    private string $code;

    #[Assert\NotBlank]
    #[Assert\Length(max: 80)]
    #[ORM\Column(length: 80)]
    private string $name;

    #[ORM\Column(options: ['default' => true], columnDefinition: 'TINYINT(1) NOT NULL DEFAULT 1')]
    private bool $active = true;

    public function __construct(
        Tenant $tenant,
        AcademicYear $academicYear,
        AcademicGrade $academicGrade,
        SchoolShift $schoolShift,
        string $code,
        string $name
    ) {
        self::assertSameTenant(
            $tenant,
            $academicYear,
            $academicGrade,
            $schoolShift
        );

        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->academicYear = $academicYear;
        $this->academicGrade = $academicGrade;
        $this->schoolShift = $schoolShift;
        $this->code = self::normalizeCode($code);
        $this->name = self::normalizeName($name);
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
    public function academicGrade(): AcademicGrade
    {
        return $this->academicGrade;
    }
    public function schoolShift(): SchoolShift
    {
        return $this->schoolShift;
    }

    public function campus(): Campus
    {
        return $this->schoolShift->campus();
    }

    public function code(): string
    {
        return $this->code;
    }
    public function name(): string
    {
        return $this->name;
    }
    public function isActive(): bool
    {
        return $this->active;
    }

    public function rename(string $name): void
    {
        $this->name = self::normalizeName($name);
    }

    public function changeCode(string $code): void
    {
        $this->code = self::normalizeCode($code);
    }


    public function changeContext(
        AcademicYear $academicYear,
        AcademicGrade $academicGrade,
        SchoolShift $schoolShift
    ): void {
        self::assertSameTenant(
            $this->tenant,
            $academicYear,
            $academicGrade,
            $schoolShift
        );

        $this->academicYear = $academicYear;
        $this->academicGrade = $academicGrade;
        $this->schoolShift = $schoolShift;
    }

    public function activate(): void
    {
        $this->active = true;
    }
    public function deactivate(): void
    {
        $this->active = false;
    }

    private static function assertSameTenant(
        Tenant $tenant,
        AcademicYear $academicYear,
        AcademicGrade $academicGrade,
        SchoolShift $schoolShift
    ): void {
        $tenantId = $tenant->id();

        if (
            !$academicYear->tenant()->id()->equals($tenantId) ||
            !$academicGrade->tenant()->id()->equals($tenantId) ||
            !$schoolShift->tenant()->id()->equals($tenantId)
        ) {
            throw new \InvalidArgumentException(
                'Año, grado, jornada y grupo deben pertenecer al mismo tenant.'
            );
        }
    }

    private static function normalizeCode(string $code): string
    {
        $code = strtoupper(trim($code));

        if ('' === $code || mb_strlen($code) > 30) {
            throw new \InvalidArgumentException(
                'El código del grupo debe tener entre 1 y 30 caracteres.'
            );
        }

        return $code;
    }

    private static function normalizeName(string $name): string
    {
        $name = trim($name);

        if ('' === $name || mb_strlen($name) > 80) {
            throw new \InvalidArgumentException(
                'El nombre del grupo debe tener entre 1 y 80 caracteres.'
            );
        }

        return $name;
    }
}
