<?php

declare(strict_types=1);

namespace App\Academic\Infrastructure\Persistence\Doctrine\Entity;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'teaching_assignments')]
#[ORM\UniqueConstraint(
    name: 'uq_teaching_assignment_identity',
    columns: ['tenant_id', 'teacher_user_id', 'subject_id', 'academic_group_id']
)]
#[ORM\Index(
    name: 'idx_teaching_assignment_teacher_active',
    columns: ['tenant_id', 'teacher_user_id', 'active']
)]
#[ORM\Index(
    name: 'idx_teaching_assignment_group_active',
    columns: ['tenant_id', 'academic_group_id', 'active']
)]
final class TeachingAssignment
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', referencedColumnName: 'id', nullable: false)]
    private Tenant $tenant;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'teacher_user_id', referencedColumnName: 'id', nullable: false)]
    private User $teacher;

    #[ORM\ManyToOne(targetEntity: Subject::class)]
    #[ORM\JoinColumn(name: 'subject_id', referencedColumnName: 'id', nullable: false)]
    private Subject $subject;

    #[ORM\ManyToOne(targetEntity: AcademicGroup::class)]
    #[ORM\JoinColumn(name: 'academic_group_id', referencedColumnName: 'id', nullable: false)]
    private AcademicGroup $academicGroup;

    #[ORM\Column(name: 'starts_on', type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $startsOn = null;

    #[ORM\Column(name: 'ends_on', type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $endsOn = null;

    #[ORM\Column(options: ['default' => true], columnDefinition: 'TINYINT(1) NOT NULL DEFAULT 1')]
    private bool $active = true;

    public function __construct(
        Tenant $tenant,
        User $teacher,
        Subject $subject,
        AcademicGroup $academicGroup,
        ?\DateTimeImmutable $startsOn = null,
        ?\DateTimeImmutable $endsOn = null
    ) {
        self::assertSameTenant(
            $tenant,
            $teacher,
            $subject,
            $academicGroup
        );

        self::assertDates(
            $academicGroup,
            $startsOn,
            $endsOn
        );

        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->teacher = $teacher;
        $this->subject = $subject;
        $this->academicGroup = $academicGroup;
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
    public function teacher(): User
    {
        return $this->teacher;
    }
    public function subject(): Subject
    {
        return $this->subject;
    }
    public function academicGroup(): AcademicGroup
    {
        return $this->academicGroup;
    }

    public function academicYear(): AcademicYear
    {
        return $this->academicGroup->academicYear();
    }

    public function startsOn(): ?\DateTimeImmutable
    {
        return $this->startsOn;
    }
    public function endsOn(): ?\DateTimeImmutable
    {
        return $this->endsOn;
    }
    public function isActive(): bool
    {
        return $this->active;
    }

    public function changeDates(
        ?\DateTimeImmutable $startsOn,
        ?\DateTimeImmutable $endsOn
    ): void {
        self::assertDates(
            $this->academicGroup,
            $startsOn,
            $endsOn
        );

        $this->startsOn = $startsOn;
        $this->endsOn = $endsOn;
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
        User $teacher,
        Subject $subject,
        AcademicGroup $academicGroup
    ): void {
        $tenantId = $tenant->id();

        if (
            !$teacher->tenant()->id()->equals($tenantId) ||
            !$subject->tenant()->id()->equals($tenantId) ||
            !$academicGroup->tenant()->id()->equals($tenantId)
        ) {
            throw new \InvalidArgumentException(
                'Docente, asignatura, grupo y asignación deben pertenecer al mismo tenant.'
            );
        }
    }

    private static function assertDates(
        AcademicGroup $academicGroup,
        ?\DateTimeImmutable $startsOn,
        ?\DateTimeImmutable $endsOn
    ): void {
        if (null !== $startsOn && null !== $endsOn && $endsOn < $startsOn) {
            throw new \InvalidArgumentException(
                'La fecha final de la asignación no puede ser anterior a la inicial.'
            );
        }

        $academicYear = $academicGroup->academicYear();
        $yearStartsOn = $academicYear->startsOn();
        $yearEndsOn = $academicYear->endsOn();

        if (($startsOn !== null && $yearEndsOn !== null && $startsOn > $yearEndsOn)
            || ($endsOn !== null && $yearStartsOn !== null && $endsOn < $yearStartsOn)) {
            throw new \InvalidArgumentException('La asignación debe coincidir con el año académico.');
        }

        if (
            null !== $startsOn &&
            null !== $yearStartsOn &&
            $startsOn < $yearStartsOn
        ) {
            throw new \InvalidArgumentException(
                'La asignación no puede iniciar antes del año académico.'
            );
        }

        if (
            null !== $endsOn &&
            null !== $yearEndsOn &&
            $endsOn > $yearEndsOn
        ) {
            throw new \InvalidArgumentException(
                'La asignación no puede finalizar después del año académico.'
            );
        }
    }
}
