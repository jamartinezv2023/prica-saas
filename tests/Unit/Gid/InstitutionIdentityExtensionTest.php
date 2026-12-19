<?php

declare(strict_types=1);

namespace App\Tests\Unit\Gid;

use App\Twig\InstitutionIdentityExtension;
use PHPUnit\Framework\TestCase;

final class InstitutionIdentityExtensionTest extends TestCase
{
    public function testExternalCrossTenantAndActiveAssetsRejected(): void
    {
        $prefix = 'brand/tenants/example/';
        foreach (['https://example.org/brand.png','//example.org/x.png','brand/tenants/other/logo.png',
            'brand/tenants/example/../logo.png','brand/tenants/example/logo.svg',
            'brand/tenants/example/logo.png?x=1','brand/tenants/example/nonexistent.png',null] as $path) {
            self::assertNull(InstitutionIdentityExtension::localAsset($path, $prefix));
        }
    }
}
