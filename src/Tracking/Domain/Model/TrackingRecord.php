<?php

declare(strict_types=1);

namespace App\Tracking\Domain\Model;

use App\Tracking\Domain\ValueObject\TrackingCategory;
use App\Tracking\Domain\ValueObject\TrackingRecordStatus;

final class TrackingRecord
{
    private TrackingRecordStatus $status;

    public function __construct(
        private readonly string $id,
        private readonly string $tenantId,
        private readonly string $studentId,
        private readonly string $authorUserId,
        private readonly TrackingCategory $category,
        private readonly string $title,
        private readonly string $content,
        private readonly \DateTimeImmutable $occurredAt,
        private readonly \DateTimeImmutable $createdAt,
        private readonly ?string $academicGroupId = null,
        private readonly ?string $subjectId = null,
        private readonly ?string $evidenceId = null,
    ) {
        self::assertIdentifier(
            $this->id,
            'id'
        );

        self::assertIdentifier(
            $this->tenantId,
            'tenantId'
        );

        self::assertIdentifier(
            $this->studentId,
            'studentId'
        );

        self::assertIdentifier(
            $this->authorUserId,
            'authorUserId'
        );

        if ($this->academicGroupId !== null) {
            self::assertIdentifier(
                $this->academicGroupId,
                'academicGroupId'
            );
        }

        if ($this->subjectId !== null) {
            self::assertIdentifier(
                $this->subjectId,
                'subjectId'
            );
        }

        if ($this->evidenceId !== null) {
            self::assertIdentifier(
                $this->evidenceId,
                'evidenceId'
            );
        }

        if (trim($this->title) === '') {
            throw new \InvalidArgumentException(
                'Tracking title cannot be empty.'
            );
        }

        if (
            mb_strlen(
                trim($this->title)
            ) > 180
        ) {
            throw new \InvalidArgumentException(
                'Tracking title cannot exceed 180 characters.'
            );
        }

        if (trim($this->content) === '') {
            throw new \InvalidArgumentException(
                'Tracking content cannot be empty.'
            );
        }

        if (
            $this->occurredAt >
            $this->createdAt
        ) {
            throw new \InvalidArgumentException(
                'Occurrence cannot be later than creation.'
            );
        }

        $this->status =
            TrackingRecordStatus::ACTIVE;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function tenantId(): string
    {
        return $this->tenantId;
    }

    public function studentId(): string
    {
        return $this->studentId;
    }

    public function authorUserId(): string
    {
        return $this->authorUserId;
    }

    public function category(): TrackingCategory
    {
        return $this->category;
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

    public function academicGroupId(): ?string
    {
        return $this->academicGroupId;
    }

    public function subjectId(): ?string
    {
        return $this->subjectId;
    }

    public function evidenceId(): ?string
    {
        return $this->evidenceId;
    }

    public function status(): TrackingRecordStatus
    {
        return $this->status;
    }

    public function belongsToTenant(
        string $tenantId
    ): bool {
        return hash_equals(
            $this->tenantId,
            trim($tenantId)
        );
    }

    public function archive(): void
    {
        $this->status =
            TrackingRecordStatus::ARCHIVED;
    }

    private static function assertIdentifier(
        string $value,
        string $field
    ): void {
        if (trim($value) === '') {
            throw new \InvalidArgumentException(
                sprintf(
                    'Identifier %s cannot be empty.',
                    $field
                )
            );
        }
    }
}
