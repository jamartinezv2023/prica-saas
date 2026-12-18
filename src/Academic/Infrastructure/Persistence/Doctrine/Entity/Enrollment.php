<?php

declare(strict_types=1);

namespace App\Academic\Infrastructure\Persistence\Doctrine\Entity;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'enrollments')]
#[ORM\UniqueConstraint(
    name: 'uq_enrollment_tenant_group_student',
    columns: ['tenant_id', 'academic_group_id', 'student_id']
)]
#[ORM\Index(
    name: 'idx_enrollment_group_status',
    columns: ['tenant_id', 'academic_group_id', 'status']
)]
#[ORM\Index(
    name: 'idx_enrollment_student_status',
    columns: ['tenant_id', 'student_id', 'status']
)]
final class Enrollment
{
    public const STATUS_ACTIVE = 'ACTIVE';
    public const STATUS_WITHDRAWN = 'WITHDRAWN';
    public const STATUS_TRANSFERRED = 'TRANSFERRED';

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

    #[ORM\ManyToOne(targetEntity: Student::class)]
    #[ORM\JoinColumn(
        name: 'student_id',
        referencedColumnName: 'id',
        nullable: false
    )]
    private Student $student;

    #[ORM\ManyToOne(targetEntity: AcademicGroup::class)]
    #[ORM\JoinColumn(
        name: 'academic_group_id',
        referencedColumnName: 'id',
        nullable: false
    )]
    private AcademicGroup $academicGroup;

    #[ORM\Column(name: 'enrolled_on', type: 'date_immutable')]
    private \DateTimeImmutable $enrolledOn;

    #[ORM\Column(length: 20)]
    private string $status = self::STATUS_ACTIVE;

    public function __construct(
        Tenant $tenant,
        Student $student,
        AcademicGroup $academicGroup,
        ?\DateTimeImmutable $enrolledOn = null
    ) {
        if (
            !$student->tenant()->id()->equals($tenant->id())
            || !$academicGroup->tenant()->id()->equals($tenant->id())
        ) {
            throw new \InvalidArgumentException(
                'Estudiante, grupo y matrícula deben pertenecer al mismo tenant.'
            );
        }

        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->student = $student;
        $this->academicGroup = $academicGroup;
        $this->enrolledOn = $enrolledOn ?? new \DateTimeImmutable('today');
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function tenant(): Tenant
    {
        return $this->tenant;
    }

    public function student(): Student
    {
        return $this->student;
    }

    public function academicGroup(): AcademicGroup
    {
        return $this->academicGroup;
    }

    public function enrolledOn(): \DateTimeImmutable
    {
        return $this->enrolledOn;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function activate(): void
    {
        $this->status = self::STATUS_ACTIVE;
    }

    public function withdraw(): void
    {
        $this->status = self::STATUS_WITHDRAWN;
    }
}
