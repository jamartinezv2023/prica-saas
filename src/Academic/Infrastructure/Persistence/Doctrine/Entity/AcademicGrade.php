<?php

declare(strict_types=1);

namespace App\Academic\Infrastructure\Persistence\Doctrine\Entity;

use App\Academic\Domain\ValueObject\EducationStage;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'academic_grades')]
#[ORM\UniqueConstraint(
    name: 'uq_academic_grade_tenant_code',
    columns: ['tenant_id', 'code']
)]
#[ORM\Index(
    name: 'idx_academic_grade_tenant_stage_active',
    columns: ['tenant_id', 'education_stage', 'active']
)]
final class AcademicGrade
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', referencedColumnName: 'id', nullable: false)]
    private Tenant $tenant;

    #[Assert\NotBlank]
    #[Assert\Length(max: 30)]
    #[ORM\Column(length: 30)]
    private string $code;

    #[Assert\NotBlank]
    #[Assert\Length(max: 80)]
    #[ORM\Column(length: 80)]
    private string $name;

    #[ORM\Column(name: 'education_stage', length: 30, enumType: EducationStage::class)]
    private EducationStage $educationStage;

    #[Assert\Range(min: 0, max: 65535)]
    #[ORM\Column(
        name: 'sort_order',
        type: 'smallint',
        options: ['unsigned' => true],
        columnDefinition: 'SMALLINT UNSIGNED NOT NULL'
    )]
    private int $sortOrder;

    #[ORM\Column(options: ['default' => true], columnDefinition: 'TINYINT(1) NOT NULL DEFAULT 1')]
    private bool $active = true;

    public function __construct(
        Tenant $tenant,
        string $code,
        string $name,
        EducationStage $educationStage,
        int $sortOrder
    ) {
        if ($sortOrder < 0 || $sortOrder > 65535) {
            throw new \InvalidArgumentException(
                'El orden del grado debe estar entre 0 y 65535.'
            );
        }

        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->code = self::normalizeCode($code);
        $this->name = self::normalizeName($name);
        $this->educationStage = $educationStage;
        $this->sortOrder = $sortOrder;
    }

    public function id(): Uuid
    {
        return $this->id;
    }
    public function tenant(): Tenant
    {
        return $this->tenant;
    }
    public function code(): string
    {
        return $this->code;
    }
    public function name(): string
    {
        return $this->name;
    }
    public function educationStage(): EducationStage
    {
        return $this->educationStage;
    }
    public function sortOrder(): int
    {
        return $this->sortOrder;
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

    public function changeEducationStage(EducationStage $educationStage): void
    {
        $this->educationStage = $educationStage;
    }

    public function changeSortOrder(int $sortOrder): void
    {
        if ($sortOrder < 0 || $sortOrder > 65535) {
            throw new \InvalidArgumentException(
                'El orden del grado debe estar entre 0 y 65535.'
            );
        }

        $this->sortOrder = $sortOrder;
    }

    public function activate(): void
    {
        $this->active = true;
    }
    public function deactivate(): void
    {
        $this->active = false;
    }

    private static function normalizeCode(string $code): string
    {
        $code = strtoupper(trim($code));

        if ('' === $code || mb_strlen($code) > 30) {
            throw new \InvalidArgumentException(
                'El código del grado debe tener entre 1 y 30 caracteres.'
            );
        }

        return $code;
    }

    private static function normalizeName(string $name): string
    {
        $name = trim($name);

        if ('' === $name || mb_strlen($name) > 80) {
            throw new \InvalidArgumentException(
                'El nombre del grado debe tener entre 1 y 80 caracteres.'
            );
        }

        return $name;
    }
}
