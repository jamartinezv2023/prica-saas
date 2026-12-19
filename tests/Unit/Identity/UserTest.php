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

    public function testSuccessfulLoginClearsLockAndAttempts(): void
    {
        $user = $this->createUser();
        $user->activate();
        $user->registerFailedAttempt(1, 15);
        $user->registerSuccessfulLogin();

        self::assertSame(User::STATUS_ACTIVE, $user->status());
        self::assertSame(0, $user->failedAttempts());
        self::assertNull($user->lockedUntil());
        self::assertFalse($user->isLocked());
        self::assertNotNull($user->lastLoginAt());
    }

    public function testInvalidLockPolicyDoesNotChangeState(): void
    {
        $user = $this->createUser();

        try {
            $user->registerFailedAttempt(0, 15);
            self::fail('Invalid lock policy accepted.');
        } catch (\InvalidArgumentException) {
            self::assertSame(0, $user->failedAttempts());
            self::assertSame(User::STATUS_PENDING, $user->status());
            self::assertNull($user->lockedUntil());
        }
    }

    public function testPasswordChangeAndConfirmation(): void
    {
        $user = $this->createUser();
        $user->changePasswordHash('replacement-hash', true);

        self::assertSame('replacement-hash', $user->getPassword());
        self::assertTrue($user->mustChangePassword());

        $user->confirmPasswordChange();

        self::assertFalse($user->mustChangePassword());
        self::assertNotNull($user->updatedAt());
    }

    public function testDisablingMfaRemovesStoredSecret(): void
    {
        $user = $this->createUser();
        $user->enableMfa('encrypted-secret');
        $user->disableMfa();

        self::assertFalse($user->isMfaEnabled());
        self::assertNull($user->totpSecretEncrypted());
    }

    public function testRejectsCrossTenantPersonAssociation(): void
    {
        $user = $this->createUser();
        $person = new Person(new Tenant('otro', 'Otro tenant'), 'Ana', 'Gomez');

        try {
            $user->associatePerson($person);
            self::fail('Cross-tenant association accepted.');
        } catch (\InvalidArgumentException) {
            self::assertNull($user->person());
        }
    }

    public function testDeactivationChangesStatus(): void
    {
        $user = $this->createUser();
        $user->activate();
        $user->deactivate();

        self::assertSame(User::STATUS_INACTIVE, $user->status());
        self::assertFalse($user->isLocked());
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
