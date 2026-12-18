<?php

declare(strict_types=1);

namespace App\Inclusion\Infrastructure\Persistence\Doctrine\Entity;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicYear;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Student;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'inclusion_piar_plans')]
#[ORM\UniqueConstraint(name: 'uq_piar_student_year', columns: ['tenant_id','student_id','academic_year_id'])]
final class PiarPlan
{
    #[ORM\Id] #[ORM\Column(type: 'uuid')]
    private Uuid $id;
    #[ORM\ManyToOne(targetEntity: Tenant::class)] #[ORM\JoinColumn(name: 'tenant_id', nullable: false)]
    private Tenant $tenant;
    #[ORM\ManyToOne(targetEntity: Student::class)] #[ORM\JoinColumn(name: 'student_id', nullable: false)]
    private Student $student;
    #[ORM\ManyToOne(targetEntity: AcademicYear::class)] #[ORM\JoinColumn(name: 'academic_year_id', nullable: false)]
    private AcademicYear $academicYear;
    #[ORM\ManyToOne(targetEntity: User::class)] #[ORM\JoinColumn(name: 'created_by_user_id', nullable: false)]
    private User $createdBy;
    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;
    #[ORM\Version] #[ORM\Column(type: 'integer')]
    private int $version = 1;
    /** @var array<string, string> */
    #[ORM\Column(type: 'json')]
    private array $sections = [];
    public const SECTIONS = ['characterization','pedagogical_assessment','barriers','adjustments','learning_goals','follow_up','family_agreements'];
    public function __construct(Tenant $tenant, Student $student, AcademicYear $academicYear, User $createdBy)
    {
        if (!$student->tenant()->id()->equals($tenant->id()) || !$academicYear->tenant()->id()->equals($tenant->id()) || !$createdBy->tenantId()->equals($tenant->id())) {
            throw new \DomainException('PIAR_TENANT_MISMATCH');
        }
        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->student = $student;
        $this->academicYear = $academicYear;
        $this->createdBy = $createdBy;
        $this->createdAt = new \DateTimeImmutable();
    }
    public function id(): Uuid
    {
        return $this->id;
    }
    public function version(): int
    {
        return $this->version;
    }
    /** @return array<string, string> */
    public function sections(): array
    {
        return $this->sections;
    }
    // Plain text only until the rich-content sanitization contract is integrated.
    public function setSection(string $key, string $value): void
    {
        if (!in_array($key, self::SECTIONS, true) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > 20000) {
            throw new \InvalidArgumentException('PIAR_SECTION_INVALID');
        }
        $this->sections[$key] = trim($value);
    }
}
