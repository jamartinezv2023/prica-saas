<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\Role;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class RoleTest extends TestCase
{
    public function testCreaRolGlobalDelSistema(): void
    {
        $role = Role::system(
            ' super_admin ',
            'Superadministrador'
        );

        self::assertSame('SUPER_ADMIN', $role->code());
        self::assertSame(
            'Superadministrador',
            $role->name()
        );
        self::assertTrue($role->isSystem());
        self::assertFalse($role->isTenantRole());
        self::assertNull($role->tenantId());
    }

    public function testCreaRolPertenecienteAUnTenant(): void
    {
        $tenantId = Uuid::v7();

        $role = Role::tenant(
            $tenantId,
            'teacher',
            'Docente'
        );

        self::assertSame('TEACHER', $role->code());
        self::assertSame('Docente', $role->name());
        self::assertFalse($role->isSystem());
        self::assertTrue($role->isTenantRole());
        self::assertTrue($role->belongsToTenant($tenantId));
    }

    public function testDetectaQueRolNoPerteneceAOtroTenant(): void
    {
        $role = Role::tenant(
            Uuid::v7(),
            'TEACHER',
            'Docente'
        );

        self::assertFalse(
            $role->belongsToTenant(Uuid::v7())
        );
    }

    public function testPermiteRenombrarRol(): void
    {
        $role = Role::system(
            'AUDITOR',
            'Auditor'
        );

        $role->rename('Auditor institucional');

        self::assertSame(
            'Auditor institucional',
            $role->name()
        );
    }

    public function testRechazaRolDeSistemaConTenant(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Role(
            'ADMIN',
            'Administrador',
            Uuid::v7(),
            true
        );
    }

    public function testRechazaCodigoVacio(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Role::system(
            '   ',
            'Administrador'
        );
    }

    public function testRechazaCodigoInvalido(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Role::system(
            'rol con espacios',
            'Administrador'
        );
    }

    public function testRechazaNombreVacio(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Role::system(
            'ADMIN',
            '   '
        );
    }
}
