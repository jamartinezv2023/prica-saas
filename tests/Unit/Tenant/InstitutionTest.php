<?php

declare(strict_types=1);

namespace App\Tests\Unit\Tenant;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Institution;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use PHPUnit\Framework\TestCase;

final class InstitutionTest extends TestCase
{
    public function testCreaInstitucionConValoresIniciales(): void
    {
        $tenant = $this->createTenant();

        $institution = new Institution(
            $tenant,
            'Institución Educativa Sagrada Familia'
        );

        self::assertSame($tenant, $institution->tenant());
        self::assertSame(
            'Institución Educativa Sagrada Familia',
            $institution->legalName()
        );
        self::assertSame(
            Institution::DEFAULT_TIME_ZONE,
            $institution->timeZone()
        );
        self::assertNull($institution->nit());
        self::assertNull($institution->email());
    }

    public function testPermiteActualizarIdentificacionYContacto(): void
    {
        $institution = new Institution(
            $this->createTenant(),
            'Institución Demo'
        );

        $institution->changeIdentification(
            '900123456-7',
            '176520000001'
        );

        $institution->changeContact(
            '  RECTORIA@EJEMPLO.EDU.CO ',
            '6021234567'
        );

        self::assertSame('900123456-7', $institution->nit());
        self::assertSame(
            '176520000001',
            $institution->daneCode()
        );
        self::assertSame(
            'rectoria@ejemplo.edu.co',
            $institution->email()
        );
        self::assertSame('6021234567', $institution->phone());
    }

    public function testRechazaCorreoInvalido(): void
    {
        $institution = new Institution(
            $this->createTenant(),
            'Institución Demo'
        );

        $this->expectException(\InvalidArgumentException::class);

        $institution->changeContact(
            'correo-invalido',
            null
        );
    }

    public function testRechazaZonaHorariaInvalida(): void
    {
        $institution = new Institution(
            $this->createTenant(),
            'Institución Demo'
        );

        $this->expectException(\InvalidArgumentException::class);

        $institution->changeTimeZone('Zona/QueNoExiste');
    }

    public function testNoPermiteRazonSocialVacia(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Institution(
            $this->createTenant(),
            '   '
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
