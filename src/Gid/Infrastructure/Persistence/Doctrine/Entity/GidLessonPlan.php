<?php

declare(strict_types=1);

namespace App\Gid\Infrastructure\Persistence\Doctrine\Entity;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\TeachingAssignment;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'gid_lesson_plans')]
#[ORM\Index(name: 'idx_gid_plan_tenant_assignment', columns: ['tenant_id', 'teaching_assignment_id'])]
final class GidLessonPlan
{
    public const STATUS_DRAFT = 'DRAFT';
    public const STATUS_SUBMITTED = 'SUBMITTED';
    public const STATUS_ARCHIVED = 'ARCHIVED';

    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', referencedColumnName: 'id', nullable: false)]
    private Tenant $tenant;

    #[ORM\ManyToOne(targetEntity: TeachingAssignment::class)]
    #[ORM\JoinColumn(name: 'teaching_assignment_id', referencedColumnName: 'id', nullable: false)]
    private TeachingAssignment $assignment;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'created_by_user_id', referencedColumnName: 'id', nullable: false)]
    private User $createdBy;

    #[ORM\Column(length: 180)]
    private string $title;

    #[ORM\Column(type: 'text')]
    private string $objectives;

    #[ORM\Column(type: 'text')]
    private string $activities;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $assessment = null;

    #[ORM\Column(length: 20)]
    private string $status = self::STATUS_DRAFT;

    #[ORM\Column(name: 'pre_archive_status', length: 20, nullable: true)]
    private ?string $preArchiveStatus = null;

    #[ORM\Column(type: 'integer')]
    private int $version = 1;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        Tenant $tenant,
        TeachingAssignment $assignment,
        User $createdBy,
        string $title,
        string $objectives,
        string $activities,
        ?string $assessment = null
    ) {
        if (!$assignment->tenant()->id()->equals($tenant->id()) ||
            !$createdBy->tenantId()->equals($tenant->id()) ||
            !$assignment->teacher()->id()->equals($createdBy->id())) {
            throw new \DomainException('GID_ASSIGNMENT_OWNERSHIP_MISMATCH');
        }
        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->assignment = $assignment;
        $this->createdBy = $createdBy;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
        $this->initializeContent($title, $objectives, $activities, $assessment);
    }

    #[ORM\ManyToOne(targetEntity: GidAreaRevision::class)]
    #[ORM\JoinColumn(name: 'area_revision_id', nullable: true)]
    private ?GidAreaRevision $areaRevision = null;
    public function areaRevision(): ?GidAreaRevision
    {
        return $this->areaRevision;
    }
    public function attachAreaRevision(GidAreaRevision $revision, User $actor): void
    {
        if ($this->areaRevision !== null || $this->status !== self::STATUS_DRAFT || !$revision->compatible($this->assignment, $actor)) {
            throw new \DomainException('Revisión curricular incompatible');
        }
        $this->areaRevision = $revision;
    }
    public function id(): Uuid
    {
        return $this->id;
    }
    public function tenant(): Tenant
    {
        return $this->tenant;
    }
    public function assignment(): TeachingAssignment
    {
        return $this->assignment;
    }
    public function createdBy(): User
    {
        return $this->createdBy;
    }
    public function title(): string
    {
        return $this->title;
    }
    public function objectives(): string
    {
        return $this->objectives;
    }
    public function activities(): string
    {
        return $this->activities;
    }
    public function assessment(): ?string
    {
        return $this->assessment;
    }
    public function status(): string
    {
        return $this->status;
    }
    public function version(): int
    {
        return $this->version;
    }
    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function revise(string $title, string $objectives, string $activities, ?string $assessment = null, bool $increment = true): void
    {
        if ($this->status !== self::STATUS_DRAFT) {
            throw new \DomainException('GID_PLAN_NOT_EDITABLE');
        }
        if (!$increment) {
            throw new \DomainException('GID_PLAN_VERSION_BYPASS_FORBIDDEN');
        }
        $this->initializeContent($title, $objectives, $activities, $assessment);
        ++$this->version;
        $this->updatedAt = new \DateTimeImmutable();
    }

    private function initializeContent(string $title, string $objectives, string $activities, ?string $assessment): void
    {
        $title = trim($title);
        $objectives = trim($objectives);
        $activities = trim($activities);
        $assessment = $assessment === null ? null : trim($assessment);
        if ($title === '' || mb_strlen($title) > 180 || $objectives === '' || $activities === '') {
            throw new \InvalidArgumentException('GID_PLAN_REQUIRED_FIELDS_INVALID');
        }
        $this->title = $title;
        $this->objectives = $objectives;
        $this->activities = $activities;
        $this->assessment = $assessment === '' ? null : $assessment;
    }

    public function archive(): void
    {
        if ($this->status === self::STATUS_ARCHIVED) {
            throw new \DomainException('GID_ALREADY_ARCHIVED');
        }
        $this->preArchiveStatus = $this->status;
        $this->status = self::STATUS_ARCHIVED;
        ++$this->version;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function restore(): void
    {
        if ($this->status !== self::STATUS_ARCHIVED) {
            throw new \DomainException('GID_NOT_ARCHIVED');
        }
        if (!in_array($this->preArchiveStatus, [self::STATUS_DRAFT, self::STATUS_SUBMITTED], true)) {
            throw new \DomainException('GID_ARCHIVE_ORIGIN_INVALID');
        }
        $this->status = $this->preArchiveStatus;
        $this->preArchiveStatus = null;
        ++$this->version;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function submit(): void
    {
        if ($this->status !== self::STATUS_DRAFT) {
            throw new \DomainException('GID_PLAN_ALREADY_SUBMITTED');
        }
        $this->status = self::STATUS_SUBMITTED;
        ++$this->version;
        $this->updatedAt = new \DateTimeImmutable();
    }
}
