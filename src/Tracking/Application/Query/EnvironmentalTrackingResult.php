<?php

declare(strict_types=1);

namespace App\Tracking\Application\Query;

final readonly class EnvironmentalTrackingResult
{
    public function __construct(
        public string $id,
        public string $studentId,
        public string $authorUserId,
        public string $title,
        public string $content,
        public \DateTimeImmutable $occurredAt,
        public \DateTimeImmutable $createdAt,
        public string $status,
        public ?string $academicGroupId,
        public ?string $subjectId,
        public ?string $evidenceId,
    ) {
    }
}