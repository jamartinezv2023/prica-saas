<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\Permission;
use PHPUnit\Framework\TestCase;

final class PermissionTest extends TestCase
{
    public function testCreaPermisoNormalizado(): void
    {
        $permission = new Permission(
            ' evidence:create ',
            'Crear evidencias',
            ' evidence '
        );

        self::assertSame(
            'EVIDENCE:CREATE',
            $permission->code()
        );
        self::assertSame(
            'Crear evidencias',
            $permission->name()
        );
        self::assertSame(
            'EVIDENCE',
            $permission->module()
        );
    }

    public function testPermiteRenombrarPermiso(): void
    {
        $permission = $this->createPermission();

        $permission->rename('Registrar evidencias');

        self::assertSame(
            'Registrar evidencias',
            $permission->name()
        );
    }

    public function testPermiteCambiarModulo(): void
    {
        $permission = $this->createPermission();

        $permission->changeModule(' reports ');

        self::assertSame(
            'REPORTS',
            $permission->module()
        );
    }

    public function testRechazaCodigoVacio(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Permission(
            '   ',
            'Crear evidencias',
            'EVIDENCE'
        );
    }

    public function testRechazaCodigoConFormatoInvalido(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Permission(
            'evidence crear',
            'Crear evidencias',
            'EVIDENCE'
        );
    }

    public function testRechazaNombreVacio(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Permission(
            'EVIDENCE:CREATE',
            '   ',
            'EVIDENCE'
        );
    }

    public function testRechazaModuloVacio(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Permission(
            'EVIDENCE:CREATE',
            'Crear evidencias',
            '   '
        );
    }

    private function createPermission(): Permission
    {
        return new Permission(
            'EVIDENCE:CREATE',
            'Crear evidencias',
            'EVIDENCE'
        );
    }
}
