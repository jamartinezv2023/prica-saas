<?php

declare(strict_types=1);

namespace App\Evidence\Infrastructure\Persistence\Doctrine\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'evidences')]
#[ORM\Index(
    name: 'idx_evidence_tenant_date',
    columns: ['tenant_id', 'evidence_date']
)]
#[ORM\Index(
    name: 'idx_evidence_tenant_status',
    columns: ['tenant_id', 'status']
)]
final class Evidence
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\Column(name: 'tenant_id', type: 'uuid')]
    private Uuid $tenantId;

    #[ORM\Column(name: 'author_user_id', type: 'uuid')]
    private Uuid $authorUserId;

    #[ORM\Column(name: 'campus_id', type: 'uuid')]
    private Uuid $campusId;

    #[ORM\Column(name: 'academic_period_id', type: 'uuid')]
    private Uuid $academicPeriodId;

    #[ORM\Column(name: 'area_id', type: 'uuid')]
    private Uuid $areaId;

    /**
     * @var non-empty-string
     */
    #[ORM\Column(length: 180)]
    private string $title;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description;

    #[ORM\Column(name: 'evidence_date', type: 'date_immutable')]
    private \DateTimeImmutable $evidenceDate;

    #[ORM\Column(length: 30)]
    private string $status = 'REGISTERED';

    #[ORM\Column(length: 30)]
    private string $visibility = 'INSTITUTIONAL';

    #[ORM\Column(options: ['default' => 1])]
    private int $version = 1;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(
        name: 'updated_at',
        type: 'datetime_immutable',
        nullable: true
    )]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct(
        Uuid $tenantId,
        Uuid $authorUserId,
        Uuid $campusId,
        Uuid $academicPeriodId,
        Uuid $areaId,
        string $title,
        ?string $description,
        \DateTimeImmutable $evidenceDate,
    ) {
        $title = trim($title);

        if ($title === '') {
            throw new \InvalidArgumentException(
                'El título de la evidencia no puede estar vacío.'
            );
        }

        $description = null === $description
            ? null
            : trim($description);

        $this->id = Uuid::v7();
        $this->tenantId = $tenantId;
        $this->authorUserId = $authorUserId;
        $this->campusId = $campusId;
        $this->academicPeriodId = $academicPeriodId;
        $this->areaId = $areaId;
        $this->title = $title;
        $this->description = '' === $description
            ? null
            : $description;
        $this->evidenceDate = $evidenceDate;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function tenantId(): Uuid
    {
        return $this->tenantId;
    }

    public function authorUserId(): Uuid
    {
        return $this->authorUserId;
    }

    public function campusId(): Uuid
    {
        return $this->campusId;
    }

    public function academicPeriodId(): Uuid
    {
        return $this->academicPeriodId;
    }

    public function areaId(): Uuid
    {
        return $this->areaId;
    }

    /**
     * @return non-empty-string
     */
    public function title(): string
    {
        return $this->title;
    }

    public function description(): ?string
    {
        return $this->description;
    }

    public function evidenceDate(): \DateTimeImmutable
    {
        return $this->evidenceDate;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function visibility(): string
    {
        return $this->visibility;
    }

    public function version(): int
    {
        return $this->version;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function rename(string $title): void
    {
        $title = trim($title);

        if ($title === '') {
            throw new \InvalidArgumentException(
                'El título de la evidencia no puede estar vacío.'
            );
        }

        $this->title = $title;
        $this->markAsUpdated();
    }

    public function changeDescription(?string $description): void
    {
        $description = null === $description
            ? null
            : trim($description);

        $this->description = '' === $description
            ? null
            : $description;

        $this->markAsUpdated();
    }

    public function publish(): void
    {
        $this->status = 'PUBLISHED';
        $this->markAsUpdated();
    }

    public function archive(): void
    {
        $this->status = 'ARCHIVED';
        $this->markAsUpdated();
    }

    public function restrictVisibility(): void
    {
        $this->visibility = 'RESTRICTED';
        $this->markAsUpdated();
    }

    public function makeInstitutional(): void
    {
        $this->visibility = 'INSTITUTIONAL';
        $this->markAsUpdated();
    }

    private function markAsUpdated(): void
    {
        ++$this->version;
        $this->updatedAt = new \DateTimeImmutable();
    }
}
