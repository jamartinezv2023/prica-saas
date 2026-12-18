<?php

declare(strict_types=1);

namespace App\Tracking\Infrastructure\Persistence\Doctrine\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'tracking_records')]
#[ORM\Index(
    name: 'idx_tracking_tenant_student_occurred',
    columns: ['tenant_id', 'student_id', 'occurred_at', 'id']
)]
#[ORM\Index(
    name: 'idx_tracking_tenant_category_occurred',
    columns: ['tenant_id', 'category', 'occurred_at']
)]
#[ORM\Index(
    name: 'idx_tracking_tenant_status',
    columns: ['tenant_id', 'status']
)]
final class TrackingRecord
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(name: 'tenant_id', type: 'uuid')]
    private Uuid $tenantId;

    #[ORM\Column(name: 'student_id', type: 'uuid')]
    private Uuid $studentId;

    #[ORM\Column(name: 'author_user_id', type: 'uuid')]
    private Uuid $authorUserId;

    #[ORM\Column(length: 64)]
    private string $category;

    #[ORM\Column(length: 32)]
    private string $status;

    #[ORM\Column(length: 180)]
    private string $title;

    #[ORM\Column(type: 'text')]
    private string $content;

    #[ORM\Column(name: 'occurred_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $occurredAt;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(
        name: 'academic_group_id',
        type: 'uuid',
        nullable: true
    )]
    private ?Uuid $academicGroupId;

    #[ORM\Column(
        name: 'subject_id',
        type: 'uuid',
        nullable: true
    )]
    private ?Uuid $subjectId;

    #[ORM\Column(
        name: 'evidence_id',
        type: 'uuid',
        nullable: true
    )]
    private ?Uuid $evidenceId;

    public function __construct(
        Uuid $id,
        Uuid $tenantId,
        Uuid $studentId,
        Uuid $authorUserId,
        string $category,
        string $status,
        string $title,
        string $content,
        \DateTimeImmutable $occurredAt,
        \DateTimeImmutable $createdAt,
        ?Uuid $academicGroupId = null,
        ?Uuid $subjectId = null,
        ?Uuid $evidenceId = null,
    ) {
        $this->id = $id;
        $this->tenantId = $tenantId;
        $this->studentId = $studentId;
        $this->authorUserId = $authorUserId;
        $this->category = $category;
        $this->status = $status;
        $this->title = $title;
        $this->content = $content;
        $this->occurredAt = $occurredAt;
        $this->createdAt = $createdAt;
        $this->academicGroupId = $academicGroupId;
        $this->subjectId = $subjectId;
        $this->evidenceId = $evidenceId;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function tenantId(): Uuid
    {
        return $this->tenantId;
    }

    public function studentId(): Uuid
    {
        return $this->studentId;
    }

    public function authorUserId(): Uuid
    {
        return $this->authorUserId;
    }

    public function category(): string
    {
        return $this->category;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function content(): string
    {
        return $this->content;
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function academicGroupId(): ?Uuid
    {
        return $this->academicGroupId;
    }

    public function subjectId(): ?Uuid
    {
        return $this->subjectId;
    }

    public function evidenceId(): ?Uuid
    {
        return $this->evidenceId;
    }

    public function synchronizeStatus(
        string $status
    ): void {
        $this->status = $status;
    }
}
