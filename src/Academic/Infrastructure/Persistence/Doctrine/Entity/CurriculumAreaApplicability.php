<?php

declare(strict_types=1);

namespace App\Academic\Infrastructure\Persistence\Doctrine\Entity;

use App\Academic\Domain\ValueObject\CurriculumClassification;
use App\Academic\Domain\ValueObject\CurriculumScope;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'curriculum_area_applicabilities')]
#[ORM\UniqueConstraint(
    name: 'uq_curriculum_area_applicability',
    columns: [
        'tenant_id',
        'subject_area_id',
        'curriculum_scope',
        'classification',
    ]
)]
#[ORM\Index(
    name: 'idx_curriculum_applicability_tenant',
    columns: ['tenant_id']
)]
#[ORM\Index(
    name: 'idx_curriculum_applicability_area',
    columns: ['subject_area_id']
)]
final class CurriculumAreaApplicability
{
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

    #[ORM\ManyToOne(targetEntity: SubjectArea::class)]
    #[ORM\JoinColumn(
        name: 'subject_area_id',
        referencedColumnName: 'id',
        nullable: false
    )]
    private SubjectArea $subjectArea;

    #[ORM\Column(
        name: 'curriculum_scope',
        type: 'string',
        length: 30,
        enumType: CurriculumScope::class
    )]
    private CurriculumScope $curriculumScope;

    #[ORM\Column(
        type: 'string',
        length: 40,
        enumType: CurriculumClassification::class
    )]
    private CurriculumClassification $classification;

    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    #[ORM\Column(
        name: 'legal_source',
        type: 'string',
        length: 255
    )]
    private string $legalSource;

    #[ORM\Column(
        options: ['default' => true],
        columnDefinition: 'TINYINT(1) NOT NULL DEFAULT 1'
    )]
    private bool $active = true;

    public function __construct(
        Tenant $tenant,
        SubjectArea $subjectArea,
        CurriculumScope $curriculumScope,
        CurriculumClassification $classification,
        string $legalSource
    ) {
        $legalSource = trim($legalSource);

        if ($legalSource === '') {
            throw new \InvalidArgumentException(
                'Legal source must not be empty.'
            );
        }

        if (
            $subjectArea->tenant()->id()->toRfc4122() !==
            $tenant->id()->toRfc4122()
        ) {
            throw new \InvalidArgumentException(
                'Subject area must belong to the same tenant.'
            );
        }

        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->subjectArea = $subjectArea;
        $this->curriculumScope = $curriculumScope;
        $this->classification = $classification;
        $this->legalSource = $legalSource;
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

    public function curriculumScope(): CurriculumScope
    {
        return $this->curriculumScope;
    }

    public function classification(): CurriculumClassification
    {
        return $this->classification;
    }

    public function legalSource(): string
    {
        return $this->legalSource;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function changeLegalSource(
        string $legalSource
    ): void {
        $legalSource = trim($legalSource);

        if ($legalSource === '') {
            throw new \InvalidArgumentException(
                'Legal source must not be empty.'
            );
        }

        $this->legalSource = $legalSource;
    }

    public function activate(): void
    {
        $this->active = true;
    }

    public function deactivate(): void
    {
        $this->active = false;
    }
}
