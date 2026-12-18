<?php

declare(strict_types=1);

namespace App\Gid\Infrastructure\Persistence\Doctrine\Entity;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\{AcademicPeriod, TeachingAssignment};
use App\Gid\Domain\Service\CurricularContent;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'gid_area_revisions')]
#[ORM\UniqueConstraint(name: 'uniq_area_revision', columns: ['series_id', 'revision_number'])]
final class GidAreaRevision
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;
    #[ORM\Column(type: 'uuid')]
    private Uuid $seriesId;
    #[ORM\Column]
    private int $revisionNumber;
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private TeachingAssignment $assignment;
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private AcademicPeriod $period;
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $author;
    /** @var array<string, string> */
    #[ORM\Column(type: 'json')]
    private array $content;
    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    /** @param array<string, mixed> $content */
    public function __construct(TeachingAssignment $assignment, AcademicPeriod $period, User $author, array $content, ?self $previous = null)
    {
        if (!$assignment->teacher()->id()->equals($author->id())
            || !$assignment->tenant()->id()->equals($author->tenantId())
            || !$period->tenant()->id()->equals($author->tenantId())
            || !$period->academicYear()->id()->equals($assignment->academicYear()->id())) {
            throw new \DomainException('Contexto incompatible');
        }
        if ($previous !== null && (!$previous->assignment->id()->equals($assignment->id())
            || !$previous->period->id()->equals($period->id())
            || !$previous->author->id()->equals($author->id()))) {
            throw new \DomainException('Revisión incompatible');
        }
        $normalized = (new CurricularContent())->normalize('AREA', $content);
        if (mb_strlen($normalized['title']) > 180) {
            throw new \InvalidArgumentException('Título demasiado largo');
        }

        $this->id = Uuid::v7();
        $this->seriesId = $previous->seriesId ?? $this->id;
        $this->revisionNumber = ($previous->revisionNumber ?? 0) + 1;
        $this->assignment = $assignment;
        $this->period = $period;
        $this->author = $author;
        $this->content = $normalized;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function id(): Uuid
    {
        return $this->id;
    }
    public function seriesId(): Uuid
    {
        return $this->seriesId;
    }
    public function revisionNumber(): int
    {
        return $this->revisionNumber;
    }
    /** @return array<string, string> */
    public function content(): array
    {
        return $this->content;
    }
    public function assignment(): TeachingAssignment
    {
        return $this->assignment;
    }
    public function period(): AcademicPeriod
    {
        return $this->period;
    }
    public function author(): User
    {
        return $this->author;
    }
    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function compatible(TeachingAssignment $target, User $actor): bool
    {
        $sourceGroup = $this->assignment->academicGroup();
        $targetGroup = $target->academicGroup();

        return $this->author->id()->equals($actor->id())
            && $target->teacher()->id()->equals($actor->id())
            && $target->tenant()->id()->equals($actor->tenantId())
            && $this->assignment->tenant()->id()->equals($actor->tenantId())
            && $this->period->tenant()->id()->equals($actor->tenantId())
            && $target->subject()->id()->equals($this->assignment->subject()->id())
            && $targetGroup->academicGrade()->id()->equals($sourceGroup->academicGrade()->id())
            && $targetGroup->campus()->id()->equals($sourceGroup->campus()->id())
            && $targetGroup->academicYear()->id()->equals($this->period->academicYear()->id());
    }
}
