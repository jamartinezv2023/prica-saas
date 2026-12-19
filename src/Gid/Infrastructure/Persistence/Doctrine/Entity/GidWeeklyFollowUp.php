<?php

declare(strict_types=1);

namespace App\Gid\Infrastructure\Persistence\Doctrine\Entity;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'gid_weekly_follow_ups')]
#[ORM\UniqueConstraint(name: 'uq_gid_weekly_plan_week', columns: ['plan_id', 'week_start'])]
final class GidWeeklyFollowUp
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: GidLessonPlan::class)]
    #[ORM\JoinColumn(name: 'plan_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private GidLessonPlan $plan;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'author_user_id', referencedColumnName: 'id', nullable: false)]
    private User $author;

    #[ORM\Column(name: 'week_start', type: 'date_immutable')]
    private \DateTimeImmutable $weekStart;

    #[ORM\Column(type: 'text')]
    private string $progress;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $adjustments;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $recordedAt;

    #[ORM\Column(type: 'integer')]
    private int $version = 1;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $archivedAt = null;

    public function version(): int
    {
        return $this->version;
    }
    public function archivedAt(): ?\DateTimeImmutable
    {
        return $this->archivedAt;
    }
    public function revise(string $progress, ?string $adjustments): void
    {
        if ($this->archivedAt !== null) {
            throw new \DomainException('GID_WEEK_ARCHIVED');
        }
        if (trim($progress) === '') {
            throw new \InvalidArgumentException('GID_FOLLOWUP_PROGRESS_REQUIRED');
        }
        $this->progress = trim($progress);
        $this->adjustments = $adjustments === null || trim($adjustments) === '' ? null : trim($adjustments);
        ++$this->version;
    }
    public function archive(): void
    {
        if ($this->archivedAt !== null) {
            throw new \DomainException('GID_WEEK_ARCHIVED');
        }
        $this->archivedAt = new \DateTimeImmutable();
        ++$this->version;
    }

    public function __construct(GidLessonPlan $plan, User $author, \DateTimeImmutable $weekStart, string $progress, ?string $adjustments = null)
    {
        if (!$plan->tenant()->id()->equals($author->tenantId()) ||
            !$plan->createdBy()->id()->equals($author->id())) {
            throw new \DomainException('GID_FOLLOWUP_AUTHOR_NOT_AUTHORIZED');
        }
        $progress = trim($progress);
        if ($progress === '') {
            throw new \InvalidArgumentException('GID_FOLLOWUP_PROGRESS_REQUIRED');
        }
        if ($weekStart->format('N') !== '1') {
            throw new \InvalidArgumentException('GID_FOLLOWUP_WEEK_MUST_START_MONDAY');
        }
        $this->id = Uuid::v7();
        $this->plan = $plan;
        $this->author = $author;
        $this->weekStart = $weekStart->setTime(0, 0);
        $this->progress = $progress;
        $this->adjustments = $adjustments === null || trim($adjustments) === '' ? null : trim($adjustments);
        $this->recordedAt = new \DateTimeImmutable();
    }

    public function id(): Uuid
    {
        return $this->id;
    }
    public function plan(): GidLessonPlan
    {
        return $this->plan;
    }
    public function author(): User
    {
        return $this->author;
    }
    public function weekStart(): \DateTimeImmutable
    {
        return $this->weekStart;
    }
    public function progress(): string
    {
        return $this->progress;
    }
    public function adjustments(): ?string
    {
        return $this->adjustments;
    }
    public function recordedAt(): \DateTimeImmutable
    {
        return $this->recordedAt;
    }
}
