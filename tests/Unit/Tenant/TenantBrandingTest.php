<?php

declare(strict_types=1);

namespace App\Tests\Unit\Tenant;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\TenantBranding;
use PHPUnit\Framework\TestCase;

final class TenantBrandingTest extends TestCase
{
    public function testCreaIdentidadVisualConColoresPredeterminados(): void
    {
        $branding = new TenantBranding($this->createTenant());

        self::assertSame(
            TenantBranding::DEFAULT_PRIMARY_COLOR,
            $branding->primaryColor()
        );
        self::assertSame(
            TenantBranding::DEFAULT_SECONDARY_COLOR,
            $branding->secondaryColor()
        );
        self::assertSame(
            TenantBranding::DEFAULT_ACCENT_COLOR,
            $branding->accentColor()
        );
        self::assertNull($branding->logoPath());
        self::assertNull($branding->updatedAt());
    }

    public function testPermiteCambiarColores(): void
    {
        $branding = new TenantBranding($this->createTenant());

        $branding->changeColors(
            '#112233',
            '#445566',
            '#AABBCC'
        );

        self::assertSame('#112233', $branding->primaryColor());
        self::assertSame('#445566', $branding->secondaryColor());
        self::assertSame('#AABBCC', $branding->accentColor());
        self::assertNotNull($branding->updatedAt());
    }

    public function testRechazaColorInvalido(): void
    {
        $branding = new TenantBranding($this->createTenant());

        $this->expectException(\InvalidArgumentException::class);

        $branding->changeColors(
            'verde',
            '#445566',
            '#AABBCC'
        );
    }

    public function testNormalizaRutasVaciasComoNulas(): void
    {
        $branding = new TenantBranding($this->createTenant());

        $branding->changeLogoPath('   ');
        $branding->changeFaviconPath('');

        self::assertNull($branding->logoPath());
        self::assertNull($branding->faviconPath());
    }

    private function createTenant(): Tenant
    {
        return new Tenant(
            'institucion-demo',
            'Institución Educativa Demo'
        );
    }
}
