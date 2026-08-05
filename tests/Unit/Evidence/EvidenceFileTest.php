<?php

declare(strict_types=1);

namespace App\Tests\Unit\Evidence;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicPeriod;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicYear;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\SubjectArea;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\Evidence;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\EvidenceFile;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Campus;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Institution;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use PHPUnit\Framework\TestCase;

final class EvidenceFileTest extends TestCase
{
    public function testCreaArchivoConDatosNormalizados(): void
    {
        $tenant = $this->createTenant();
        $evidence = $this->createEvidence($tenant);

        $file = new EvidenceFile(
            $tenant,
            $evidence,
            ' FOTOGRAFIA ',
            'tenant/evidencias/archivo.jpg',
            ' Evidencia ambiental.jpg ',
            '.JPG',
            ' IMAGE/JPEG ',
            2048,
            strtoupper(hash('sha256', 'archivo'))
        );

        self::assertSame($tenant, $file->tenant());
        self::assertSame($evidence, $file->evidence());
        self::assertSame('FOTOGRAFIA', $file->category());
        self::assertSame(
            'tenant/evidencias/archivo.jpg',
            $file->storageKey()
        );
        self::assertSame(
            'Evidencia ambiental.jpg',
            $file->originalName()
        );
        self::assertSame('jpg', $file->extension());
        self::assertSame('image/jpeg', $file->mimeType());
        self::assertSame('2048', $file->sizeBytes());
        self::assertSame(
            hash('sha256', 'archivo'),
            $file->checksumSha256()
        );
    }

    public function testAceptaBigintComoCadena(): void
    {
        $tenant = $this->createTenant();

        $file = $this->createFile(
            $tenant,
            '18446744073709551615'
        );

        self::assertSame(
            '18446744073709551615',
            $file->sizeBytes()
        );
    }

    public function testRechazaArchivoDeOtroTenant(): void
    {
        $tenant = $this->createTenant();
        $otherTenant = new Tenant(
            'otra-institucion',
            'Otra institución'
        );

        $this->expectException(
            \InvalidArgumentException::class
        );

        new EvidenceFile(
            $tenant,
            $this->createEvidence($otherTenant),
            'DOCUMENTO',
            'evidencias/documento.pdf',
            'documento.pdf',
            'pdf',
            'application/pdf',
            1024,
            hash('sha256', 'documento')
        );
    }

    public function testRechazaTamanioCero(): void
    {
        $tenant = $this->createTenant();

        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->createFile($tenant, 0);
    }

    public function testRechazaTamanioNoNumerico(): void
    {
        $tenant = $this->createTenant();

        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->createFile($tenant, 'muchos');
    }

    public function testRechazaChecksumInvalido(): void
    {
        $tenant = $this->createTenant();

        $this->expectException(
            \InvalidArgumentException::class
        );

        new EvidenceFile(
            $tenant,
            $this->createEvidence($tenant),
            'DOCUMENTO',
            'evidencias/documento.pdf',
            'documento.pdf',
            'pdf',
            'application/pdf',
            1024,
            'checksum-invalido'
        );
    }

    public function testRechazaMimeTypeInvalido(): void
    {
        $tenant = $this->createTenant();

        $this->expectException(
            \InvalidArgumentException::class
        );

        new EvidenceFile(
            $tenant,
            $this->createEvidence($tenant),
            'DOCUMENTO',
            'evidencias/documento.pdf',
            'documento.pdf',
            'pdf',
            'tipo-invalido',
            1024,
            hash('sha256', 'documento')
        );
    }

    public function testPermiteCambiarCategoriaYNombre(): void
    {
        $tenant = $this->createTenant();
        $file = $this->createFile($tenant, 1024);

        $file->changeCategory('INFORME');
        $file->renameOriginalFile('informe-final.pdf');

        self::assertSame('INFORME', $file->category());
        self::assertSame(
            'informe-final.pdf',
            $file->originalName()
        );
    }

    private function createFile(
        Tenant $tenant,
        int|string $sizeBytes
    ): EvidenceFile {
        return new EvidenceFile(
            $tenant,
            $this->createEvidence($tenant),
            'DOCUMENTO',
            'evidencias/documento.pdf',
            'documento.pdf',
            'pdf',
            'application/pdf',
            $sizeBytes,
            hash('sha256', 'documento')
        );
    }

    private function createEvidence(
        Tenant $tenant
    ): Evidence {
        $author = new User(
            $tenant,
            'autor@example.test',
            str_repeat('a', 60)
        );

        $institution = new Institution(
            $tenant,
            'Institución Educativa Demo'
        );

        $campus = new Campus(
            $tenant,
            $institution,
            'Sede principal'
        );

        $year = new AcademicYear(
            $tenant,
            2026
        );

        $period = new AcademicPeriod(
            $tenant,
            $year,
            1,
            'Primer periodo',
            new \DateTimeImmutable('2026-01-20'),
            new \DateTimeImmutable('2026-04-10')
        );

        $area = new SubjectArea(
            $tenant,
            'PRAE',
            'Proyecto ambiental'
        );

        return new Evidence(
            $tenant,
            $author,
            $campus,
            $period,
            $area,
            'Proyecto ambiental escolar',
            'Descripción inicial',
            new \DateTimeImmutable('2026-08-04')
        );
    }

    private function createTenant(): Tenant
    {
        return new Tenant(
            'institucion-demo',
            'Institución Educativa Demo'
        );
    }
}
