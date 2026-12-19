<?php

declare(strict_types=1);

namespace App\Academic\Infrastructure\Persistence\Doctrine\Entity;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'subjects')]
#[ORM\UniqueConstraint(
    name: 'uq_subject_tenant_code',
    columns: ['tenant_id', 'code']
)]
#[ORM\UniqueConstraint(
    name: 'uq_subject_tenant_area_name',
    columns: ['tenant_id', 'subject_area_id', 'name']
)]
#[ORM\Index(
    name: 'idx_subject_tenant_area_active',
    columns: ['tenant_id', 'subject_area_id', 'active']
)]
final class Subject
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', referencedColumnName: 'id', nullable: false)]
    private Tenant $tenant;

    #[ORM\ManyToOne(targetEntity: SubjectArea::class)]
    #[ORM\JoinColumn(name: 'subject_area_id', referencedColumnName: 'id', nullable: false)]
    private SubjectArea $subjectArea;

    #[Assert\NotBlank]
    #[Assert\Length(max: 30)]
    #[ORM\Column(length: 30)]
    private string $code;

    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    #[ORM\Column(length: 120)]
    private string $name;

    #[ORM\Column(options: ['default' => true], columnDefinition: 'TINYINT(1) NOT NULL DEFAULT 1')]
    private bool $active = true;

    public function __construct(
        Tenant $tenant,
        SubjectArea $subjectArea,
        string $code,
        string $name
    ) {
        if (!$subjectArea->tenant()->id()->equals($tenant->id())) {
            throw new \InvalidArgumentException(
                'La asignatura y el área deben pertenecer al mismo tenant.'
            );
        }

        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->subjectArea = $subjectArea;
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
    public function subjectArea(): SubjectArea
    {
        return $this->subjectArea;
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

    public function changeCode(string $code): void
    {
        $this->code = self::normalizeCode($code);
    }

    public function rename(string $name): void
    {
        $this->name = self::normalizeName($name);
    }

    public function changeSubjectArea(SubjectArea $subjectArea): void
    {
        if (
            !$subjectArea->tenant()->id()->equals(
                $this->tenant->id()
            )
        ) {
            throw new \InvalidArgumentException(
                'La asignatura y el área deben pertenecer al mismo tenant.'
            );
        }

        $this->subjectArea = $subjectArea;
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
                'El código de la asignatura debe tener entre 1 y 30 caracteres.'
            );
        }

        return $code;
    }

    private static function normalizeName(string $name): string
    {
        $name = trim($name);

        if ('' === $name || mb_strlen($name) > 120) {
            throw new \InvalidArgumentException(
                'El nombre de la asignatura debe tener entre 1 y 120 caracteres.'
            );
        }

        return $name;
    }
}
