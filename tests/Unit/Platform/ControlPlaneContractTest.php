<?php

declare(strict_types=1);

namespace App\Tests\Unit\Platform;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\Role;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\UserRole;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\TenantBranding;
use PHPUnit\Framework\TestCase;

final class ControlPlaneContractTest extends TestCase
{
    public function testLifecycle(): void
    {
        $t = new Tenant('demo-prica', 'Demo');
        self::assertSame('TRIAL', $t->status());
        $t->activate();
        self::assertSame('ACTIVE', $t->status());
        $t->suspend();
        self::assertSame('SUSPENDED', $t->status());
    }
    public function testBranding(): void
    {
        $t = new Tenant('demo-prica', 'Demo');
        $b = new TenantBranding($t);
        $b->changeInstitutionShortName('Demo');
        $b->changeColors('#15803D', '#0F172A', '#2563EB');
        self::assertSame($t, $b->tenant());
        self::assertSame('Demo', $b->institutionShortName());
    }
    public function testSuperAdmin(): void
    {
        $t = new Tenant('prica-control', 'PRICA');
        $u = new User($t, 'platform@prica.invalid', '$2y$12$hashDePrueba');
        $r = Role::system('SUPER_ADMIN', 'Superadministrador');
        new UserRole($t, $u, $r);
        self::assertContains('ROLE_SUPER_ADMIN', $u->getRoles());
        self::assertTrue($r->isSystem());
    }
}
