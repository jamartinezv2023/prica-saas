<?php

declare(strict_types=1);

namespace App\Tests\Unit\Academic;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicPeriod;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicYear;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use PHPUnit\Framework\TestCase;

final class AcademicPeriodTest extends TestCase
{
    public function testCreaPeriodoPlaneado(): void
    {
        $tenant = $this->createTenant();
        $year = new AcademicYear($tenant, 2026);

        $period = new AcademicPeriod(
            $tenant,
            $year,
            1,
            'Primer periodo',
            new \DateTimeImmutable('2026-01-19'),
            new \DateTimeImmutable('2026-04-10')
        );

        self::assertSame($tenant, $period->tenant());
        self::assertSame($year, $period->academicYear());
        self::assertSame(1, $period->number());
        self::assertSame('Primer periodo', $period->name());
        self::assertTrue($period->isPlanned());
    }

    public function testRechazaAnioDeOtroTenant(): void
    {
        $tenant = $this->createTenant();

        $otherTenant = new Tenant(
            'otra-institucion',
            'Otra institución'
        );

        $year = new AcademicYear(
            $otherTenant,
            2026
        );

        $this->expectException(\InvalidArgumentException::class);

        new AcademicPeriod(
            $tenant,
            $year,
            1,
            'Primer periodo',
            new \DateTimeImmutable('2026-01-19'),
            new \DateTimeImmutable('2026-04-10')
        );
    }

    public function testRechazaNumeroFueraDelRango(): void
    {
        $tenant = $this->createTenant();

        $this->expectException(\InvalidArgumentException::class);

        new AcademicPeriod(
            $tenant,
            new AcademicYear($tenant, 2026),
            0,
            'Periodo',
            new \DateTimeImmutable('2026-01-19'),
            new \DateTimeImmutable('2026-04-10')
        );
    }

    public function testRechazaNombreVacio(): void
    {
        $tenant = $this->createTenant();

        $this->expectException(\InvalidArgumentException::class);

        new AcademicPeriod(
            $tenant,
            new AcademicYear($tenant, 2026),
            1,
            '   ',
            new \DateTimeImmutable('2026-01-19'),
            new \DateTimeImmutable('2026-04-10')
        );
    }

    public function testRechazaFechasInvertidas(): void
    {
        $tenant = $this->createTenant();

        $this->expectException(\InvalidArgumentException::class);

        new AcademicPeriod(
            $tenant,
            new AcademicYear($tenant, 2026),
            1,
            'Primer periodo',
            new \DateTimeImmutable('2026-04-10'),
            new \DateTimeImmutable('2026-01-19')
        );
    }

    public function testPermiteRenombrarYCambiarFechas(): void
    {
        $period = $this->createPeriod();

        $startsOn = new \DateTimeImmutable('2026-01-20');
        $endsOn = new \DateTimeImmutable('2026-04-15');

        $period->rename('Periodo inicial');
        $period->changeDates($startsOn, $endsOn);

        self::assertSame(
            'Periodo inicial',
            $period->name()
        );
        self::assertSame($startsOn, $period->startsOn());
        self::assertSame($endsOn, $period->endsOn());
    }

    public function testPermiteCambiarEstado(): void
    {
        $period = $this->createPeriod();

        $period->activate();

        self::assertTrue($period->isActive());

        $period->close();

        self::assertTrue($period->isClosed());

        $period->plan();

        self::assertTrue($period->isPlanned());
    }

    private function createPeriod(): AcademicPeriod
    {
        $tenant = $this->createTenant();

        return new AcademicPeriod(
            $tenant,
            new AcademicYear($tenant, 2026),
            1,
            'Primer periodo',
            new \DateTimeImmutable('2026-01-19'),
            new \DateTimeImmutable('2026-04-10')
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
