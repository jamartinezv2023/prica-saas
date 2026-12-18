<?php

declare(strict_types=1);

namespace App\Evidence\Application\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\Uuid;

final class EvidenceSupportStorage
{
    /**
     * @param array<string, list<string>> $allowedMimeExtensions
     * @param list<string> $previewableMimeTypes
     */
    public function __construct(
        private readonly string $storageRoot,
        private readonly int $maxFileBytes,
        private readonly int $maxAggregateBytes,
        private readonly array $allowedMimeExtensions,
        private readonly array $previewableMimeTypes
    ) {
    }

    /**
     * @param array<array-key, mixed> $files
     * @param list<string> $existingChecksums
     *
     * @return list<EvidenceSupportCandidate>
     */
    public function prepareMany(
        array $files,
        array $existingChecksums = []
    ): array {
        $candidates = [];
        $aggregate = 0;
        $checksums = array_fill_keys($existingChecksums, true);

        foreach ($files as $file) {
            if (!$file instanceof UploadedFile) {
                continue;
            }

            if (!$file->isValid()) {
                throw new \InvalidArgumentException(
                    sprintf(
                        'No fue posible recibir el archivo "%s".',
                        $file->getClientOriginalName()
                    )
                );
            }

            $size = (int) $file->getSize();

            if ($size <= 0) {
                throw new \InvalidArgumentException(
                    'No se permiten archivos vacíos.'
                );
            }

            if ($size > $this->maxFileBytes) {
                throw new \InvalidArgumentException(
                    sprintf(
                        'El archivo "%s" supera el límite individual de %s.',
                        $file->getClientOriginalName(),
                        $this->formatBytes($this->maxFileBytes)
                    )
                );
            }

            $aggregate += $size;

            if ($aggregate > $this->maxAggregateBytes) {
                throw new \InvalidArgumentException(
                    sprintf(
                        'Los soportes superan el límite total de %s.',
                        $this->formatBytes($this->maxAggregateBytes)
                    )
                );
            }

            $mimeType = mb_strtolower(
                trim((string) $file->getMimeType())
            );

            if (!array_key_exists($mimeType, $this->allowedMimeExtensions)) {
                throw new \InvalidArgumentException(
                    sprintf(
                        'El tipo de archivo "%s" no está permitido.',
                        $mimeType
                    )
                );
            }

            $originalName = $this->safeOriginalName(
                $file->getClientOriginalName()
            );
            $extension = mb_strtolower(
                (string) pathinfo($originalName, PATHINFO_EXTENSION)
            );

            if (
                '' === $extension
                || !in_array(
                    $extension,
                    $this->allowedMimeExtensions[$mimeType],
                    true
                )
            ) {
                throw new \InvalidArgumentException(
                    sprintf(
                        'La extensión de "%s" no corresponde con su tipo real.',
                        $originalName
                    )
                );
            }

            $checksum = hash_file('sha256', $file->getPathname());

            if (!is_string($checksum) || 64 !== strlen($checksum)) {
                throw new \RuntimeException(
                    'No fue posible calcular el SHA-256 del soporte.'
                );
            }

            if (isset($checksums[$checksum])) {
                throw new \InvalidArgumentException(
                    sprintf(
                        'El soporte "%s" está duplicado en esta evidencia.',
                        $originalName
                    )
                );
            }

            $checksums[$checksum] = true;

            $candidates[] = new EvidenceSupportCandidate(
                $file,
                $originalName,
                $extension,
                $mimeType,
                $size,
                $checksum
            );
        }

        return $candidates;
    }

    public function store(
        EvidenceSupportCandidate $candidate,
        Uuid $tenantId,
        Uuid $evidenceId
    ): string {
        $directory = sprintf(
            '%s/%s/%s',
            $tenantId->toRfc4122(),
            $evidenceId->toRfc4122(),
            substr($candidate->checksumSha256(), 0, 2)
        );

        $storageKey = sprintf(
            '%s/%s.%s',
            $directory,
            Uuid::v7()->toRfc4122(),
            $candidate->extension()
        );

        $absoluteDirectory = $this->absoluteDirectory($directory);

        if (
            !is_dir($absoluteDirectory)
            && !mkdir($absoluteDirectory, 0770, true)
            && !is_dir($absoluteDirectory)
        ) {
            throw new \RuntimeException(
                'No fue posible crear el directorio privado de soportes.'
            );
        }

        $destination = $this->absolutePathForWrite($storageKey);

        if (!copy($candidate->uploadedFile()->getPathname(), $destination)) {
            throw new \RuntimeException(
                'No fue posible almacenar el soporte.'
            );
        }

        @chmod($destination, 0660);

        $storedChecksum = hash_file('sha256', $destination);

        if ($storedChecksum !== $candidate->checksumSha256()) {
            @unlink($destination);

            throw new \RuntimeException(
                'La verificación SHA-256 del soporte almacenado falló.'
            );
        }

        return $storageKey;
    }

    public function absolutePath(string $storageKey): string
    {
        $path = $this->absolutePathForWrite($storageKey);

        if (!is_file($path)) {
            throw new \RuntimeException(
                'El soporte físico no está disponible.'
            );
        }

        return $path;
    }

    public function deleteIfExists(string $storageKey): void
    {
        $path = $this->absolutePathForWrite($storageKey);

        if (is_file($path) && !unlink($path)) {
            throw new \RuntimeException(
                'No fue posible eliminar el soporte físico.'
            );
        }
    }

    public function isPreviewable(string $mimeType): bool
    {
        return in_array(
            mb_strtolower(trim($mimeType)),
            $this->previewableMimeTypes,
            true
        );
    }

    private function absoluteDirectory(string $relative): string
    {
        $this->assertStorageKey($relative);

        return rtrim($this->storageRoot, '/\\')
            . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }

    private function absolutePathForWrite(string $storageKey): string
    {
        $this->assertStorageKey($storageKey);

        return rtrim($this->storageRoot, '/\\')
            . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $storageKey);
    }

    private function assertStorageKey(string $storageKey): void
    {
        if (
            1 !== preg_match(
                '/^[0-9a-f-]{36}\/[0-9a-f-]{36}\/[a-f0-9]{2}(?:\/[0-9a-f-]{36}\.[a-z0-9]{1,15})?$/',
                $storageKey
            )
        ) {
            throw new \InvalidArgumentException(
                'La clave de almacenamiento no es válida.'
            );
        }
    }

    private function safeOriginalName(string $name): string
    {
        $name = basename(str_replace('\\', '/', trim($name)));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = trim($name);

        if ('' === $name) {
            throw new \InvalidArgumentException(
                'El archivo debe tener un nombre válido.'
            );
        }

        if (mb_strlen($name) > 255) {
            throw new \InvalidArgumentException(
                'El nombre original del archivo supera 255 caracteres.'
            );
        }

        return $name;
    }

    private function formatBytes(int $bytes): string
    {
        return number_format($bytes / 1048576, 0, ',', '.') . ' MB';
    }
}
