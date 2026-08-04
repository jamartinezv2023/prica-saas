<?php

declare(strict_types=1);

namespace App\Tests\Unit\Academic;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicYear;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use PHPUnit\Framework\TestCase;

final class AcademicYearTest extends TestCase
{
    public function testCreaAnioAcademicoPlaneado(): void
    {
        $tenant = $this->createTenant();

        $year = new AcademicYear(
            $tenant,
            2026
        );

        self::assertSame($tenant, $year->tenant());
        self::assertSame(2026, $year->year());
        self::assertSame(
            AcademicYear::STATUS_PLANNED,
            $year->status()
        );
        self::assertTrue($year->isPlanned());
        self::assertNull($year->startsOn());
        self::assertNull($year->endsOn());
    }

    public function testPermiteCrearAnioConFechas(): void
    {
        $startsOn = new \DateTimeImmutable('2026-01-19');
        $endsOn = new \DateTimeImmutable('2026-11-27');

        $year = new AcademicYear(
            $this->createTenant(),
            2026,
            $startsOn,
            $endsOn
        );

        self::assertSame($startsOn, $year->startsOn());
        self::assertSame($endsOn, $year->endsOn());
    }

    public function testRechazaFechasInvertidas(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new AcademicYear(
            $this->createTenant(),
            2026,
            new \DateTimeImmutable('2026-12-01'),
            new \DateTimeImmutable('2026-01-01')
        );
    }

    public function testPermiteActualizarFechas(): void
    {
        $year = new AcademicYear(
            $this->createTenant(),
            2026
        );

        $startsOn = new \DateTimeImmutable('2026-01-20');
        $endsOn = new \DateTimeImmutable('2026-11-30');

        $year->changeDates($startsOn, $endsOn);

        self::assertSame($startsOn, $year->startsOn());
        self::assertSame($endsOn, $year->endsOn());
    }

    public function testPermiteCambiarEstado(): void
    {
        $year = new AcademicYear(
            $this->createTenant(),
            2026
        );

        $year->activate();

        self::assertTrue($year->isActive());

        $year->close();

        self::assertTrue($year->isClosed());

        $year->plan();

        self::assertTrue($year->isPlanned());
    }

    public function testRechazaAnioFueraDelRangoFisico(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new AcademicYear(
            $this->createTenant(),
            70000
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
