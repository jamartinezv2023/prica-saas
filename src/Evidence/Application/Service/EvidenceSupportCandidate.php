<?php

declare(strict_types=1);

namespace App\Evidence\Application\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;

final class EvidenceSupportCandidate
{
    public function __construct(
        private readonly UploadedFile $uploadedFile,
        private readonly string $originalName,
        private readonly string $extension,
        private readonly string $mimeType,
        private readonly int $sizeBytes,
        private readonly string $checksumSha256
    ) {
    }

    public function uploadedFile(): UploadedFile
    {
        return $this->uploadedFile;
    }

    public function originalName(): string
    {
        return $this->originalName;
    }

    public function extension(): string
    {
        return $this->extension;
    }

    public function mimeType(): string
    {
        return $this->mimeType;
    }

    public function sizeBytes(): int
    {
        return $this->sizeBytes;
    }

    public function checksumSha256(): string
    {
        return $this->checksumSha256;
    }
}
