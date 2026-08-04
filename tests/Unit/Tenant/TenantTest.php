<?php

declare(strict_types=1);

namespace App\Tests\Unit\Tenant;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use PHPUnit\Framework\TestCase;

final class TenantTest extends TestCase
{
    public function testCreaTenantConValoresIniciales(): void
    {
        $tenant = new Tenant(
            'institucion-demo',
            'Institución Educativa Demo'
        );

        self::assertSame('institucion-demo', $tenant->slug());
        self::assertSame(
            'Institución Educativa Demo',
            $tenant->name()
        );
        self::assertSame('TRIAL', $tenant->status());
        self::assertSame('BASIC', $tenant->planCode());
        self::assertNull($tenant->updatedAt());
    }

    public function testPermiteActivarTenant(): void
    {
        $tenant = new Tenant(
            'institucion-demo',
            'Institución Educativa Demo'
        );

        $tenant->activate();

        self::assertSame('ACTIVE', $tenant->status());
        self::assertNotNull($tenant->updatedAt());
    }

    public function testNoPermiteNombreVacio(): void
    {
        $tenant = new Tenant(
            'institucion-demo',
            'Institución Educativa Demo'
        );

        $this->expectException(\InvalidArgumentException::class);

        $tenant->rename('   ');
    }

    public function testNormalizaCodigoDelPlan(): void
    {
        $tenant = new Tenant(
            'institucion-demo',
            'Institución Educativa Demo'
        );

        $tenant->changePlan(' premium ');

        self::assertSame('PREMIUM', $tenant->planCode());
    }
}
