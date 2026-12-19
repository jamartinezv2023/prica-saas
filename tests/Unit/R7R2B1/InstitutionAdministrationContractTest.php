<?php

declare(strict_types=1);

namespace App\Tests\Unit\R7R2B1;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Institution;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InstitutionAdministrationContractTest extends TestCase
{
    private function institution(): Institution
    {
        $tenant = new Tenant(
            'r7-r2-b1-unit',
            'R7 R2 B1 Unit',
            'BASIC'
        );

        return new Institution(
            $tenant,
            'Institucion de prueba'
        );
    }

    public function testTerritorialEntityCanBeChangedAndNormalized(): void
    {
        $institution = $this->institution();

        $institution->changeTerritorialEntity('  Entidad territorial de prueba  ');

        self::assertSame(
            'Entidad territorial de prueba',
            $institution->territorialEntity()
        );

        $institution->changeTerritorialEntity('   ');

        self::assertNull($institution->territorialEntity());
    }

    #[DataProvider('validRegistryStatuses')]
    public function testRegistryStatusAcceptsAllowedValues(
        string $status
    ): void {
        $institution = $this->institution();

        $institution->changeRegistryStatus($status);

        self::assertSame(
            $status,
            $institution->registryStatus()
        );
    }

    /** @return list<array{string}> */
    public static function validRegistryStatuses(): array
    {
        return [
            ['UNVERIFIED'],
            ['VERIFIED'],
            ['REVIEW_REQUIRED'],
        ];
    }

    public function testRegistryStatusRejectsInvalidValue(): void
    {
        $institution = $this->institution();

        $this->expectException(\InvalidArgumentException::class);

        $institution->changeRegistryStatus('ACTIVE');
    }

    public function testSourceMetadataIsIndependent(): void
    {
        $institution = $this->institution();

        $institution->changeSourceMetadata([
            'source' => 'unit-test',
        ]);
        $institution->changeRegistryStatus('VERIFIED');

        self::assertSame(
            ['source' => 'unit-test'],
            $institution->sourceMetadata()
        );
        self::assertSame(
            'VERIFIED',
            $institution->registryStatus()
        );
    }

    public function testRegistryStatusDoesNotMutateTenantStatus(): void
    {
        $institution = $this->institution();
        $before = $institution->tenant()->status();

        $institution->changeRegistryStatus('REVIEW_REQUIRED');

        self::assertSame(
            $before,
            $institution->tenant()->status()
        );
    }
}
