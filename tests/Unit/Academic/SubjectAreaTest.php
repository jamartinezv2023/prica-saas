<?php

declare(strict_types=1);

namespace App\Tests\Unit\Academic;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\SubjectArea;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use PHPUnit\Framework\TestCase;

final class SubjectAreaTest extends TestCase
{
    public function testCreaAreaActivaYNormalizaCodigo(): void
    {
        $tenant = $this->createTenant();

        $area = new SubjectArea(
            $tenant,
            ' mat ',
            'Matemáticas'
        );

        self::assertSame($tenant, $area->tenant());
        self::assertSame('MAT', $area->code());
        self::assertSame('Matemáticas', $area->name());
        self::assertTrue($area->isActive());
    }

    public function testPermiteCambiarCodigoYNombre(): void
    {
        $area = $this->createArea();

        $area->changeCode('fis');
        $area->rename('Física');

        self::assertSame('FIS', $area->code());
        self::assertSame('Física', $area->name());
    }

    public function testPermiteDesactivarYActivar(): void
    {
        $area = $this->createArea();

        $area->deactivate();

        self::assertFalse($area->isActive());

        $area->activate();

        self::assertTrue($area->isActive());
    }

    public function testRechazaCodigoVacio(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new SubjectArea(
            $this->createTenant(),
            '   ',
            'Matemáticas'
        );
    }

    public function testRechazaNombreVacio(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new SubjectArea(
            $this->createTenant(),
            'MAT',
            '   '
        );
    }

    public function testRechazaCodigoDemasiadoLargo(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new SubjectArea(
            $this->createTenant(),
            str_repeat('A', 31),
            'Matemáticas'
        );
    }

    private function createArea(): SubjectArea
    {
        return new SubjectArea(
            $this->createTenant(),
            'MAT',
            'Matemáticas'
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
