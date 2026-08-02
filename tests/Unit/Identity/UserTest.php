<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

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
        self::assertSame(
            'docente@ejemplo.com',
            $user->email()
        );
    }

    public function testIncluyeRolUsuarioPorDefecto(): void
    {
        $user = $this->createUser();

        self::assertContains(
            'ROLE_USER',
            $user->getRoles()
        );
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

    public function testPermiteDesactivarMfa(): void
    {
        $user = $this->createUser();

        $user->enableMfa('secreto-cifrado');
        $user->disableMfa();

        self::assertFalse($user->isMfaEnabled());
        self::assertNull($user->totpSecretEncrypted());
    }

    public function testRechazaCorreoInvalido(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->createUser('correo-invalido');
    }

    private function createUser(
        string $email = 'docente@ejemplo.com'
    ): User {
        return new User(
            Uuid::v7(),
            $email,
            '$2y$12$hashDePrueba'
        );
    }
}
