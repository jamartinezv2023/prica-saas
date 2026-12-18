<?php

declare(strict_types=1);

namespace App\Gid\Infrastructure\Persistence\Doctrine\Entity;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'gid_weekly_follow_up_revisions')]
#[ORM\UniqueConstraint(name: 'uq_gid_week_revision', columns: ['follow_up_id', 'revision_number'])]
final class GidWeeklyFollowUpRevision
{
    #[ORM\Id] #[ORM\Column(type: 'uuid', unique: true)] private Uuid $id;
    #[ORM\ManyToOne(targetEntity: GidWeeklyFollowUp::class)]
    #[ORM\JoinColumn(name: 'follow_up_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private GidWeeklyFollowUp $followUp;
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'author_user_id', referencedColumnName: 'id', nullable: false)] private User $author;
    #[ORM\Column(type: 'integer')] private int $revisionNumber;
    #[ORM\Column(type: 'text')] private string $progress;
    #[ORM\Column(type: 'text', nullable: true)] private ?string $adjustments;
    #[ORM\Column(type: 'datetime_immutable', nullable: true)] private ?\DateTimeImmutable $archivedAt;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $recordedAt;
    public function __construct(GidWeeklyFollowUp $followUp, User $author)
    {
        if (!$followUp->plan()->tenant()->id()->equals($author->tenantId()) || !$followUp->author()->id()->equals($author->id())) {
            throw new \DomainException('GID_WEEK_AUTHOR_FORBIDDEN');
        }
        $this->id = Uuid::v7();
        $this->followUp = $followUp;
        $this->author = $author;
        $this->revisionNumber = $followUp->version();
        $this->progress = $followUp->progress();
        $this->adjustments = $followUp->adjustments();
        $this->archivedAt = $followUp->archivedAt();
        $this->recordedAt = new \DateTimeImmutable();
    }
    public function revisionNumber(): int
    {
        return $this->revisionNumber;
    }
}
