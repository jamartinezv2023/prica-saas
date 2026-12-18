<?php

declare(strict_types=1);

namespace App\Evidence\Application\Receipt;

use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\Evidence;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\EvidenceFile;

final class EvidenceReceiptBuilder
{
    /**
     * @param list<EvidenceFile> $files
     */
    public function build(Evidence $evidence, array $files): EvidenceReceipt
    {
        $person = $evidence->author()->person();
        $authorName = null !== $person
            ? $person->fullName()
            : 'Usuario institucional';

        $institution = $evidence->campus()->institution();
        $timeZone = new \DateTimeZone($institution->timeZone());

        $supports = array_map(
            static fn (EvidenceFile $file): array => [
                'originalName' => $file->originalName(),
                'mimeType' => $file->mimeType(),
                'sizeBytes' => $file->sizeBytes(),
                'checksumSha256' => $file->checksumSha256(),
                'createdAt' => $file->createdAt(),
            ],
            $files,
        );

        return new EvidenceReceipt(
            receiptCode: 'EVID-' . strtoupper($evidence->id()->toRfc4122()),
            evidenceId: $evidence->id()->toRfc4122(),
            institutionName: $institution->legalName(),
            campusName: $evidence->campus()->name(),
            academicYear: $evidence->academicPeriod()->academicYear()->year(),
            academicPeriod: $evidence->academicPeriod()->name(),
            areaName: $evidence->area()->name(),
            authorName: $authorName,
            title: $evidence->title(),
            description: $evidence->description(),
            evidenceDate: $evidence->evidenceDate(),
            status: $evidence->status(),
            visibility: $evidence->visibility(),
            version: $evidence->version(),
            createdAt: $evidence->createdAt(),
            renderedAt: new \DateTimeImmutable('now', $timeZone),
            supports: $supports,
        );
    }
}
