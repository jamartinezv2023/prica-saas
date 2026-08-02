<?php

declare(strict_types=1);

namespace App\Tests\Unit\Tenant;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Campus;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Institution;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use PHPUnit\Framework\TestCase;

final class CampusTest extends TestCase
{
    public function testCreaSedeActiva(): void
    {
        $tenant = $this->createTenant();

        $institution = new Institution(
            $tenant,
            'Institución Educativa Demo'
        );

        $campus = new Campus(
            $tenant,
            $institution,
            'Sede Principal'
        );

        self::assertSame($tenant, $campus->tenant());
        self::assertSame($institution, $campus->institution());
        self::assertSame('Sede Principal', $campus->name());
        self::assertTrue($campus->isActive());
    }

    public function testPermiteDesactivarYActivarSede(): void
    {
        $campus = $this->createCampus();

        $campus->deactivate();

        self::assertFalse($campus->isActive());

        $campus->activate();

        self::assertTrue($campus->isActive());
    }

    public function testPermiteActualizarDatosDeSede(): void
    {
        $campus = $this->createCampus();

        $campus->changeDaneCode('176520000001');
        $campus->changeAddress('Carrera 10 # 20-30');

        self::assertSame(
            '176520000001',
            $campus->daneCode()
        );

        self::assertSame(
            'Carrera 10 # 20-30',
            $campus->address()
        );
    }

    public function testRechazaSedeDeOtroTenant(): void
    {
        $tenantInstitution = new Tenant(
            'tenant-uno',
            'Institución Uno'
        );

        $institution = new Institution(
            $tenantInstitution,
            'Institución Uno'
        );

        $differentTenant = new Tenant(
            'tenant-dos',
            'Institución Dos'
        );

        $this->expectException(\InvalidArgumentException::class);

        new Campus(
            $differentTenant,
            $institution,
            'Sede Inválida'
        );
    }

    public function testNoPermiteNombreVacio(): void
    {
        $tenant = $this->createTenant();

        $institution = new Institution(
            $tenant,
            'Institución Demo'
        );

        $this->expectException(\InvalidArgumentException::class);

        new Campus(
            $tenant,
            $institution,
            '   '
        );
    }

    private function createCampus(): Campus
    {
        $tenant = $this->createTenant();

        return new Campus(
            $tenant,
            new Institution(
                $tenant,
                'Institución Educativa Demo'
            ),
            'Sede Principal'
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
