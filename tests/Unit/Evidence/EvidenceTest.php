<?php

declare(strict_types=1);

namespace App\Tests\Unit\Evidence;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicPeriod;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicYear;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\SubjectArea;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\Evidence;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Campus;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Institution;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use PHPUnit\Framework\TestCase;

final class EvidenceTest extends TestCase
{
    public function testCreaEvidenciaConRelacionesYValoresIniciales(): void
    {
        $fixture = $this->createFixture();
        $evidence = $fixture['evidence'];

        self::assertSame(
            $fixture['tenant'],
            $evidence->tenant()
        );
        self::assertSame(
            $fixture['author'],
            $evidence->author()
        );
        self::assertSame(
            $fixture['campus'],
            $evidence->campus()
        );
        self::assertSame(
            $fixture['period'],
            $evidence->academicPeriod()
        );
        self::assertSame(
            $fixture['area'],
            $evidence->area()
        );

        self::assertTrue(
            $evidence->tenantId()->equals(
                $fixture['tenant']->id()
            )
        );
        self::assertTrue(
            $evidence->authorUserId()->equals(
                $fixture['author']->id()
            )
        );
        self::assertTrue(
            $evidence->campusId()->equals(
                $fixture['campus']->id()
            )
        );
        self::assertTrue(
            $evidence->academicPeriodId()->equals(
                $fixture['period']->id()
            )
        );
        self::assertTrue(
            $evidence->areaId()->equals(
                $fixture['area']->id()
            )
        );

        self::assertSame(
            'Proyecto ambiental escolar',
            $evidence->title()
        );
        self::assertSame(
            'Descripción inicial',
            $evidence->description()
        );
        self::assertSame(
            Evidence::STATUS_REGISTERED,
            $evidence->status()
        );
        self::assertSame(
            Evidence::VISIBILITY_INSTITUTIONAL,
            $evidence->visibility()
        );
        self::assertSame(1, $evidence->version());
        self::assertNull($evidence->updatedAt());
    }

    public function testRechazaAutorDeOtroTenant(): void
    {
        $fixture = $this->createFixture();
        $otherTenant = $this->createTenant('otro');

        $author = new User(
            $otherTenant,
            'otro.autor@example.test',
            str_repeat('a', 60)
        );

        $this->expectException(
            \InvalidArgumentException::class
        );

        new Evidence(
            $fixture['tenant'],
            $author,
            $fixture['campus'],
            $fixture['period'],
            $fixture['area'],
            'Evidencia',
            null,
            new \DateTimeImmutable('2026-08-04')
        );
    }

    public function testRechazaCampusDeOtroTenant(): void
    {
        $fixture = $this->createFixture();
        $otherTenant = $this->createTenant('otro');

        $institution = new Institution(
            $otherTenant,
            'Otra institución'
        );

        $campus = new Campus(
            $otherTenant,
            $institution,
            'Otra sede'
        );

        $this->expectException(
            \InvalidArgumentException::class
        );

        new Evidence(
            $fixture['tenant'],
            $fixture['author'],
            $campus,
            $fixture['period'],
            $fixture['area'],
            'Evidencia',
            null,
            new \DateTimeImmutable('2026-08-04')
        );
    }

    public function testRechazaPeriodoDeOtroTenant(): void
    {
        $fixture = $this->createFixture();
        $otherTenant = $this->createTenant('otro');

        $year = new AcademicYear(
            $otherTenant,
            2026
        );

        $period = new AcademicPeriod(
            $otherTenant,
            $year,
            1,
            'Primer periodo',
            new \DateTimeImmutable('2026-01-20'),
            new \DateTimeImmutable('2026-04-10')
        );

        $this->expectException(
            \InvalidArgumentException::class
        );

        new Evidence(
            $fixture['tenant'],
            $fixture['author'],
            $fixture['campus'],
            $period,
            $fixture['area'],
            'Evidencia',
            null,
            new \DateTimeImmutable('2026-08-04')
        );
    }

    public function testRechazaAreaDeOtroTenant(): void
    {
        $fixture = $this->createFixture();
        $otherTenant = $this->createTenant('otro');

        $area = new SubjectArea(
            $otherTenant,
            'OTRA',
            'Otra área'
        );

        $this->expectException(
            \InvalidArgumentException::class
        );

        new Evidence(
            $fixture['tenant'],
            $fixture['author'],
            $fixture['campus'],
            $fixture['period'],
            $area,
            'Evidencia',
            null,
            new \DateTimeImmutable('2026-08-04')
        );
    }

    public function testRechazaTituloVacio(): void
    {
        $fixture = $this->createFixture();

        $this->expectException(
            \InvalidArgumentException::class
        );

        new Evidence(
            $fixture['tenant'],
            $fixture['author'],
            $fixture['campus'],
            $fixture['period'],
            $fixture['area'],
            '   ',
            null,
            new \DateTimeImmutable('2026-08-04')
        );
    }

    public function testPermiteEditarContenido(): void
    {
        $fixture = $this->createFixture();
        $evidence = $fixture['evidence'];

        $newDate = new \DateTimeImmutable('2026-08-05');

        $evidence->rename('Nuevo título');
        $evidence->changeDescription('Nueva descripción');
        $evidence->changeEvidenceDate($newDate);

        self::assertSame(
            'Nuevo título',
            $evidence->title()
        );
        self::assertSame(
            'Nueva descripción',
            $evidence->description()
        );
        self::assertSame(
            $newDate,
            $evidence->evidenceDate()
        );
        self::assertSame(4, $evidence->version());
        self::assertNotNull($evidence->updatedAt());
    }

    public function testActualizaContenidoComoUnaSolaOperacion(): void
    {
        $fixture = $this->createFixture();
        $evidence = $fixture['evidence'];

        $evidence->updateContent(
            'Título sincronizado',
            'Descripción sincronizada',
            new \DateTimeImmutable('2026-08-06')
        );

        self::assertSame(
            'Título sincronizado',
            $evidence->title()
        );
        self::assertSame(
            'Descripción sincronizada',
            $evidence->description()
        );
        self::assertSame(
            '2026-08-06',
            $evidence->evidenceDate()->format('Y-m-d')
        );
        self::assertSame(
            2,
            $evidence->version()
        );
        self::assertNotNull(
            $evidence->updatedAt()
        );
    }

    public function testActualizarContenidoSinCambiosNoIncrementaVersion(): void
    {
        $fixture = $this->createFixture();
        $evidence = $fixture['evidence'];

        $evidence->updateContent(
            $evidence->title(),
            $evidence->description(),
            $evidence->evidenceDate()
        );

        self::assertSame(
            1,
            $evidence->version()
        );
        self::assertNull(
            $evidence->updatedAt()
        );
    }

    public function testNormalizaDescripcionVaciaANull(): void
    {
        $fixture = $this->createFixture();
        $evidence = $fixture['evidence'];

        $evidence->changeDescription('   ');

        self::assertNull($evidence->description());
    }

    public function testPermiteTransicionesDeEstadoValidas(): void
    {
        $fixture = $this->createFixture();
        $evidence = $fixture['evidence'];

        $evidence->submitForReview();
        self::assertTrue($evidence->isInReview());

        $evidence->validate();
        self::assertTrue($evidence->isValidated());

        $evidence->reject();
        self::assertTrue($evidence->isRejected());

        $evidence->archive();
        self::assertTrue($evidence->isArchived());

        $evidence->returnToDraft();
        self::assertTrue($evidence->isDraft());

        $evidence->register();
        self::assertTrue($evidence->isRegistered());
    }

    public function testCambiarAlMismoEstadoNoIncrementaVersion(): void
    {
        $fixture = $this->createFixture();
        $evidence = $fixture['evidence'];

        $evidence->register();

        self::assertSame(1, $evidence->version());
        self::assertNull($evidence->updatedAt());
    }

    public function testPermiteCambiarVisibilidad(): void
    {
        $fixture = $this->createFixture();
        $evidence = $fixture['evidence'];

        $evidence->makePrivate();

        self::assertTrue($evidence->isPrivate());

        $evidence->makeInstitutional();

        self::assertTrue($evidence->isInstitutional());
    }

    /**
     * @return array{
     *     tenant: Tenant,
     *     author: User,
     *     campus: Campus,
     *     period: AcademicPeriod,
     *     area: SubjectArea,
     *     evidence: Evidence
     * }
     */
    private function createFixture(): array
    {
        $tenant = $this->createTenant('demo');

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

        $evidence = new Evidence(
            $tenant,
            $author,
            $campus,
            $period,
            $area,
            'Proyecto ambiental escolar',
            'Descripción inicial',
            new \DateTimeImmutable('2026-08-04')
        );

        return [
            'tenant' => $tenant,
            'author' => $author,
            'campus' => $campus,
            'period' => $period,
            'area' => $area,
            'evidence' => $evidence,
        ];
    }

    private function createTenant(string $suffix): Tenant
    {
        return new Tenant(
            "institucion-{$suffix}",
            "Institución {$suffix}"
        );
    }
}
