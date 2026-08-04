<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\MfaRecoveryCode;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use PHPUnit\Framework\TestCase;

final class MfaRecoveryCodeTest extends TestCase
{
    public function testCreaCodigoSinUtilizar(): void
    {
        $tenant = $this->createTenant();

        $code = new MfaRecoveryCode(
            $tenant,
            $this->createUser($tenant),
            hash('sha256', 'codigo-prueba')
        );

        self::assertNull($code->id());
        self::assertFalse($code->isUsed());
        self::assertNull($code->usedAt());
    }

    public function testPermiteMarcarCodigoComoUtilizado(): void
    {
        $tenant = $this->createTenant();

        $code = new MfaRecoveryCode(
            $tenant,
            $this->createUser($tenant),
            hash('sha256', 'codigo-prueba')
        );

        $code->markAsUsed();

        self::assertTrue($code->isUsed());
        self::assertNotNull($code->usedAt());
    }

    public function testRechazaSegundoUso(): void
    {
        $tenant = $this->createTenant();

        $code = new MfaRecoveryCode(
            $tenant,
            $this->createUser($tenant),
            hash('sha256', 'codigo-prueba')
        );

        $code->markAsUsed();

        $this->expectException(\DomainException::class);

        $code->markAsUsed();
    }

    public function testRechazaHashInvalido(): void
    {
        $tenant = $this->createTenant();

        $this->expectException(\InvalidArgumentException::class);

        new MfaRecoveryCode(
            $tenant,
            $this->createUser($tenant),
            'hash-invalido'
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
