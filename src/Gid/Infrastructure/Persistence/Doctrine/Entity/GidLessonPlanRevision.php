<?php

declare(strict_types=1);

namespace App\Gid\Infrastructure\Persistence\Doctrine\Entity;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'gid_lesson_plan_revisions')]
#[ORM\UniqueConstraint(name: 'uq_gid_plan_revision', columns: ['plan_id', 'revision_number'])]
final class GidLessonPlanRevision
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

    #[ORM\Column(name: 'revision_number', type: 'integer')]
    private int $revisionNumber;

    #[ORM\Column(length: 180)]
    private string $title;

    #[ORM\Column(type: 'text')]
    private string $objectives;

    #[ORM\Column(type: 'text')]
    private string $activities;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $assessment;

    #[ORM\Column(length: 20)]
    private string $status;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $recordedAt;

    public function __construct(GidLessonPlan $plan, User $author)
    {
        if (!$plan->tenant()->id()->equals($author->tenantId()) ||
            !$plan->createdBy()->id()->equals($author->id())) {
            throw new \DomainException('GID_REVISION_AUTHOR_NOT_AUTHORIZED');
        }
        $this->id = Uuid::v7();
        $this->plan = $plan;
        $this->author = $author;
        $this->revisionNumber = $plan->version();
        $this->title = $plan->title();
        $this->objectives = $plan->objectives();
        $this->activities = $plan->activities();
        $this->assessment = $plan->assessment();
        $this->status = $plan->status();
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
    public function revisionNumber(): int
    {
        return $this->revisionNumber;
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
    public function recordedAt(): \DateTimeImmutable
    {
        return $this->recordedAt;
    }
}
