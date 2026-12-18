<?php

declare(strict_types=1);

namespace App\Tracking\Application\Command;

use App\Tracking\Domain\ValueObject\TrackingCategory;

final readonly class RegisterTrackingRecord
{
    public function __construct(
        public string $id,
        public string $tenantId,
        public string $studentId,
        public string $authorUserId,
        public TrackingCategory $category,
        public string $title,
        public string $content,
        public \DateTimeImmutable $occurredAt,
        public \DateTimeImmutable $createdAt,
        public ?string $academicGroupId = null,
        public ?string $subjectId = null,
        public ?string $evidenceId = null,
    ) {
    }
}