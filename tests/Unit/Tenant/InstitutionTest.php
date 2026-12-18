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

    public function testInstitutionMasterDefaults(): void
    {
        $institution = new Institution(
            $this->createTenant(),
            'Institution Master'
        );

        self::assertNull($institution->territorialEntity());
        self::assertSame(
            'UNVERIFIED',
            $institution->registryStatus()
        );
        self::assertSame([], $institution->sourceMetadata());
    }

    public function testAllowsInstitutionMasterRegistryData(): void
    {
        $institution = new Institution(
            $this->createTenant(),
            'Institution Master'
        );

        $institution->changeTerritorialEntity(
            '  Palmira  '
        );
        $institution->changeRegistryStatus('VERIFIED');

        $metadata = [
            'source' => 'registry',
            'externalId' => 'ABC-123',
        ];

        $institution->changeSourceMetadata($metadata);

        self::assertSame(
            'Palmira',
            $institution->territorialEntity()
        );
        self::assertSame(
            'VERIFIED',
            $institution->registryStatus()
        );
        self::assertSame(
            $metadata,
            $institution->sourceMetadata()
        );
    }

    public function testAllowsClearingTerritorialEntity(): void
    {
        $institution = new Institution(
            $this->createTenant(),
            'Institution Master'
        );

        $institution->changeTerritorialEntity(
            'Valle del Cauca'
        );
        $institution->changeTerritorialEntity('   ');

        self::assertNull(
            $institution->territorialEntity()
        );
    }

    public function testAllowsReviewRequiredRegistryStatus(): void
    {
        $institution = new Institution(
            $this->createTenant(),
            'Institution Master'
        );

        $institution->changeRegistryStatus(
            'REVIEW_REQUIRED'
        );

        self::assertSame(
            'REVIEW_REQUIRED',
            $institution->registryStatus()
        );
    }

    public function testRejectsInvalidRegistryStatus(): void
    {
        $institution = new Institution(
            $this->createTenant(),
            'Institution Master'
        );

        $this->expectException(
            \InvalidArgumentException::class
        );

        $institution->changeRegistryStatus('ACTIVE');
    }

    public function testRegistryStatusDoesNotChangeTenantOperationalStatus(): void
    {
        $tenant = $this->createTenant();

        $institution = new Institution(
            $tenant,
            'Institution Master'
        );

        $before = $tenant->status();

        $institution->changeRegistryStatus('VERIFIED');

        self::assertSame(
            $before,
            $tenant->status()
        );

        self::assertSame(
            'VERIFIED',
            $institution->registryStatus()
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
