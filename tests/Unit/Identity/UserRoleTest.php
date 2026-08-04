<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\Role;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\UserRole;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use PHPUnit\Framework\TestCase;

final class UserRoleTest extends TestCase
{
    public function testAsignaRolDelMismoTenant(): void
    {
        $tenant = $this->createTenant();
        $user = $this->createUser($tenant);

        $assignment = new UserRole(
            $tenant,
            $user,
            Role::tenant(
                $tenant->id(),
                'TEACHER',
                'Docente'
            )
        );

        self::assertSame($tenant, $assignment->tenant());
        self::assertSame($user, $assignment->user());
        self::assertSame(
            'TEACHER',
            $assignment->role()->code()
        );
    }

    public function testPermiteRolGlobalDelSistema(): void
    {
        $tenant = $this->createTenant();
        $user = $this->createUser($tenant);

        new UserRole(
            $tenant,
            $user,
            Role::system(
                'SUPER_ADMIN',
                'Superadministrador'
            )
        );

        self::assertContains(
            'ROLE_SUPER_ADMIN',
            $user->getRoles()
        );
    }

    public function testRechazaRolDeOtroTenant(): void
    {
        $tenant = $this->createTenant();
        $otherTenant = new Tenant('otro', 'Otro');

        $this->expectException(\InvalidArgumentException::class);

        new UserRole(
            $tenant,
            $this->createUser($tenant),
            Role::tenant(
                $otherTenant->id(),
                'TEACHER',
                'Docente'
            )
        );
    }

    private function createUser(Tenant $tenant): User
    {
        return new User(
            $tenant,
            'docente@ejemplo.com',
            '$2y$12$hashDePrueba'
        );
    }

    private function createTenant(): Tenant
    {
        return new Tenant(
            'institucion-demo',
            'Institución Demo'
        );
    }
}
