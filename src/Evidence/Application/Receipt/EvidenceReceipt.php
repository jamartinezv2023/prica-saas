<?php

declare(strict_types=1);

namespace App\Evidence\Application\Receipt;

final readonly class EvidenceReceipt
{
    /**
     * @param list<array{
     *     originalName:string,
     *     mimeType:string,
     *     sizeBytes:string,
     *     checksumSha256:string,
     *     createdAt:\DateTimeImmutable
     * }> $supports
     */
    public function __construct(
        public string $receiptCode,
        public string $evidenceId,
        public string $institutionName,
        public string $campusName,
        public int $academicYear,
        public string $academicPeriod,
        public string $areaName,
        public string $authorName,
        public string $title,
        public ?string $description,
        public \DateTimeImmutable $evidenceDate,
        public string $status,
        public string $visibility,
        public int $version,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $renderedAt,
        public array $supports,
    ) {
    }
}
