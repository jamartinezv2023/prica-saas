<?php

declare(strict_types=1);

namespace App\Academic\Application\Import;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGroup;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class EnrollmentImportGuard
{
    public const SESSION_PREFIX = 'r6_r3.enrollment_import.';

    public function fingerprint(
        UploadedFile $file,
        Tenant $tenant,
        AcademicGroup $group
    ): string {
        $this->assertOwnedGroup($tenant, $group);

        $contentHash = hash_file('sha256', $file->getPathname());

        if (!is_string($contentHash) || 64 !== strlen($contentHash)) {
            throw new \RuntimeException(
                'No fue posible calcular la huella SHA-256 del CSV.'
            );
        }

        return hash(
            'sha256',
            implode('|', [
                'PRICA-R6-R3',
                $tenant->id()->toRfc4122(),
                $group->id()->toRfc4122(),
                $contentHash,
            ])
        );
    }

    public function sessionKey(AcademicGroup $group): string
    {
        return self::SESSION_PREFIX . $group->id()->toRfc4122();
    }

    public function assertConfirmationMatches(
        UploadedFile $file,
        Tenant $tenant,
        AcademicGroup $group,
        ?string $previewFingerprint
    ): string {
        if (
            !is_string($previewFingerprint)
            || 64 !== strlen($previewFingerprint)
            || 1 !== preg_match('/^[a-f0-9]{64}$/', $previewFingerprint)
        ) {
            throw new \InvalidArgumentException(
                'No existe una previsualización válida para confirmar.'
            );
        }

        $current = $this->fingerprint($file, $tenant, $group);

        if (!hash_equals($previewFingerprint, $current)) {
            throw new \InvalidArgumentException(
                'El CSV seleccionado para confirmar no coincide con el CSV previsualizado.'
            );
        }

        return $current;
    }

    private function assertOwnedGroup(
        Tenant $tenant,
        AcademicGroup $group
    ): void {
        if (!$group->tenant()->id()->equals($tenant->id())) {
            throw new \InvalidArgumentException(
                'El grupo no pertenece a la institución autenticada.'
            );
        }
    }
}
