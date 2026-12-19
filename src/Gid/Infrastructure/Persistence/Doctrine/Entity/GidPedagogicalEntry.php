<?php

declare(strict_types=1);

namespace App\Gid\Infrastructure\Persistence\Doctrine\Entity;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\{AcademicPeriod, Enrollment, TeachingAssignment};
use App\Gid\Domain\Service\PedagogicalRules;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'gid_pedagogical_entries')]
#[ORM\Index(name: 'idx_gid_entry_context', columns: ['assignment_id','enrollment_id','period_id'])]
final class GidPedagogicalEntry
{
    #[ORM\Id] #[ORM\Column(type: 'uuid')] private Uuid $id;
    #[ORM\ManyToOne] #[ORM\JoinColumn(nullable: false)] private TeachingAssignment $assignment;
    #[ORM\ManyToOne] #[ORM\JoinColumn(nullable: false)] private Enrollment $enrollment;
    #[ORM\ManyToOne] #[ORM\JoinColumn(nullable: false)] private AcademicPeriod $period;
    #[ORM\ManyToOne] #[ORM\JoinColumn(nullable: false)] private User $author;
    #[ORM\ManyToOne(targetEntity: self::class)] private ?self $parent;
    #[ORM\Column(length: 20)] private string $kind;
    #[ORM\Column(type: 'text')] private string $content;
    #[ORM\Column(type: 'datetime_immutable')] private \DateTimeImmutable $createdAt;
    public function __construct(TeachingAssignment $a, Enrollment $e, AcademicPeriod $p, User $u, string $kind, string $content, ?self $parent)
    {
        PedagogicalRules::assertParent($kind, $parent?->kind);
        if (!$a->teacher()->id()->equals($u->id()) || !$a->tenant()->id()->equals($u->tenantId()) || !$e->tenant()->id()->equals($u->tenantId()) || !$e->student()->tenant()->id()->equals($u->tenantId()) || !$p->tenant()->id()->equals($u->tenantId()) || !$e->academicGroup()->id()->equals($a->academicGroup()->id()) || !$p->academicYear()->id()->equals($a->academicGroup()->academicYear()->id())) {
            throw new \DomainException('Contexto incompatible');
        }
        if ($parent && (!$parent->assignment->id()->equals($a->id()) || !$parent->enrollment->id()->equals($e->id()) || !$parent->period->id()->equals($p->id()))) {
            throw new \DomainException('Antecedente ajeno');
        }
        $this->id = Uuid::v7();
        $this->assignment = $a;
        $this->enrollment = $e;
        $this->period = $p;
        $this->author = $u;
        $this->kind = $kind;
        $this->content = PedagogicalRules::text($content);
        $this->parent = $parent;
        $this->createdAt = new \DateTimeImmutable();
    }
    public function assignment(): TeachingAssignment
    {
        return $this->assignment;
    }
    public function enrollment(): Enrollment
    {
        return $this->enrollment;
    }
    public function period(): AcademicPeriod
    {
        return $this->period;
    }
    public function author(): User
    {
        return $this->author;
    }
    public function parent(): ?self
    {
        return $this->parent;
    }
    public function id(): Uuid
    {
        return $this->id;
    } public function kind(): string
    {
        return $this->kind;
    } public function content(): string
    {
        return $this->content;
    } public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
