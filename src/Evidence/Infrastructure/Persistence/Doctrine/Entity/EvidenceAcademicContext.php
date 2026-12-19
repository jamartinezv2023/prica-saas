<?php

declare(strict_types=1);

namespace App\Evidence\Infrastructure\Persistence\Doctrine\Entity;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGroup;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Enrollment;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Subject;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'evidence_academic_contexts')]
#[ORM\Index(name: 'idx_eac_tenant_group', columns: ['tenant_id', 'academic_group_id'])]
#[ORM\Index(name: 'idx_eac_tenant_subject', columns: ['tenant_id', 'subject_id'])]
#[ORM\Index(name: 'idx_eac_tenant_enrollment', columns: ['tenant_id', 'enrollment_id'])]
final class EvidenceAcademicContext
{
    #[ORM\Id]
    #[ORM\OneToOne(targetEntity: Evidence::class)]
    #[ORM\JoinColumn(name: 'evidence_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Evidence $evidence;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', referencedColumnName: 'id', nullable: false)]
    private Tenant $tenant;

    #[ORM\ManyToOne(targetEntity: AcademicGroup::class)]
    #[ORM\JoinColumn(name: 'academic_group_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?AcademicGroup $academicGroup = null;

    #[ORM\ManyToOne(targetEntity: Subject::class)]
    #[ORM\JoinColumn(name: 'subject_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Subject $subject = null;

    #[ORM\ManyToOne(targetEntity: Enrollment::class)]
    #[ORM\JoinColumn(name: 'enrollment_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Enrollment $enrollment = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct(
        Evidence $evidence,
        Tenant $tenant,
        ?AcademicGroup $academicGroup = null,
        ?Subject $subject = null,
        ?Enrollment $enrollment = null
    ) {
        $this->assertContext($evidence, $tenant, $academicGroup, $subject, $enrollment);
        $this->evidence = $evidence;
        $this->tenant = $tenant;
        $this->academicGroup = $academicGroup;
        $this->subject = $subject;
        $this->enrollment = $enrollment;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function evidence(): Evidence
    {
        return $this->evidence;
    }
    public function tenant(): Tenant
    {
        return $this->tenant;
    }
    public function academicGroup(): ?AcademicGroup
    {
        return $this->academicGroup;
    }
    public function subject(): ?Subject
    {
        return $this->subject;
    }
    public function enrollment(): ?Enrollment
    {
        return $this->enrollment;
    }
    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
    public function updatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function changeAcademicContext(
        ?AcademicGroup $academicGroup,
        ?Subject $subject,
        ?Enrollment $enrollment = null
    ): void {
        $this->assertContext($this->evidence, $this->tenant, $academicGroup, $subject, $enrollment);
        $this->academicGroup = $academicGroup;
        $this->subject = $subject;
        $this->enrollment = $enrollment;
        $this->updatedAt = new \DateTimeImmutable();
    }

    private function assertContext(
        Evidence $evidence,
        Tenant $tenant,
        ?AcademicGroup $academicGroup,
        ?Subject $subject,
        ?Enrollment $enrollment
    ): void {
        if (!$evidence->tenant()->id()->equals($tenant->id())) {
            throw new \InvalidArgumentException(
                'La evidencia y su contexto acadÃ©mico deben pertenecer al mismo tenant.'
            );
        }

        if (null !== $academicGroup && !$academicGroup->tenant()->id()->equals($tenant->id())) {
            throw new \InvalidArgumentException(
                'El grupo y la evidencia deben pertenecer al mismo tenant.'
            );
        }

        if (null !== $subject && !$subject->tenant()->id()->equals($tenant->id())) {
            throw new \InvalidArgumentException(
                'La asignatura y la evidencia deben pertenecer al mismo tenant.'
            );
        }

        if (null === $enrollment) {
            return;
        }

        if (!$enrollment->tenant()->id()->equals($tenant->id())) {
            throw new \InvalidArgumentException(
                'La matrÃ­cula y la evidencia deben pertenecer al mismo tenant.'
            );
        }

        if (Enrollment::STATUS_ACTIVE !== $enrollment->status()) {
            throw new \InvalidArgumentException(
                'La matrÃ­cula seleccionada no estÃ¡ activa.'
            );
        }

        if (null === $academicGroup) {
            throw new \InvalidArgumentException(
                'Una evidencia individual requiere el grupo acadÃ©mico de la matrÃ­cula.'
            );
        }

        if (!$enrollment->academicGroup()->id()->equals($academicGroup->id())) {
            throw new \InvalidArgumentException(
                'La matrÃ­cula seleccionada no pertenece al grupo acadÃ©mico de la evidencia.'
            );
        }
    }
}
