<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\Person;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\Role;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\UserRole;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    public function testNormalizaCorreoElectronico(): void
    {
        $user = $this->createUser(
            '  DOCENTE@EJEMPLO.COM  '
        );

        self::assertSame(
            'docente@ejemplo.com',
            $user->getUserIdentifier()
        );
    }

    public function testIniciaPendienteYCambioObligatorio(): void
    {
        $user = $this->createUser();

        self::assertSame(
            User::STATUS_PENDING,
            $user->status()
        );
        self::assertTrue($user->mustChangePassword());
        self::assertSame(0, $user->failedAttempts());
    }

    public function testIncluyeRolUsuarioPorDefecto(): void
    {
        self::assertContains(
            'ROLE_USER',
            $this->createUser()->getRoles()
        );
    }

    public function testPermiteAsignarRolPersistente(): void
    {
        $tenant = $this->createTenant();
        $user = $this->createUserForTenant($tenant);

        new UserRole(
            $tenant,
            $user,
            Role::tenant(
                $tenant->id(),
                'TEACHER',
                'Docente'
            )
        );

        self::assertContains(
            'ROLE_TEACHER',
            $user->getRoles()
        );
    }

    public function testBloqueaTrasIntentosFallidos(): void
    {
        $user = $this->createUser();

        $user->registerFailedAttempt(2, 15);
        $user->registerFailedAttempt(2, 15);

        self::assertSame(
            User::STATUS_LOCKED,
            $user->status()
        );
        self::assertTrue($user->isLocked());
        self::assertSame(2, $user->failedAttempts());
    }

    public function testPermiteActivarMfa(): void
    {
        $user = $this->createUser();

        $user->enableMfa('secreto-cifrado');

        self::assertTrue($user->isMfaEnabled());
        self::assertSame(
            'secreto-cifrado',
            $user->totpSecretEncrypted()
        );
    }

    public function testRechazaPersonaDeOtroTenant(): void
    {
        $tenant = $this->createTenant();

        $person = new Person(
            new Tenant('otro', 'Otro tenant'),
            'Ana',
            'Gómez'
        );

        $this->expectException(\InvalidArgumentException::class);

        new User(
            $tenant,
            'docente@ejemplo.com',
            '$2y$12$hashDePrueba',
            $person
        );
    }

    private function createUser(
        string $email = 'docente@ejemplo.com'
    ): User {
        return $this->createUserForTenant(
            $this->createTenant(),
            $email
        );
    }

    private function createUserForTenant(
        Tenant $tenant,
        string $email = 'docente@ejemplo.com'
    ): User {
        return new User(
            $tenant,
            $email,
            '$2y$12$hashDePrueba'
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
