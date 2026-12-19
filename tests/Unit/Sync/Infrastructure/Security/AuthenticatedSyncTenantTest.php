<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync\Infrastructure\Security;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Sync\Infrastructure\Security\AuthenticatedSyncTenant;
use App\Sync\Infrastructure\Security\AuthenticatedSyncTenantUnavailable;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

final class AuthenticatedSyncTenantTest extends TestCase
{
    public function testReturnsTenantFromAuthenticatedUser(): void
    {
        $tenant = new Tenant(
            'institution-a',
            'Institution A'
        );

        $user = new User(
            $tenant,
            'teacher@example.test',
            'password-hash'
        );

        $token = $this->createMock(
            TokenInterface::class
        );

        $token
            ->method('getUser')
            ->willReturn($user);

        $tokenStorage = $this->createMock(
            TokenStorageInterface::class
        );

        $tokenStorage
            ->method('getToken')
            ->willReturn($token);

        $tenantId = (new AuthenticatedSyncTenant(
            $tokenStorage
        ))->requireTenantId();

        self::assertSame(
            $tenant->id()->toRfc4122(),
            $tenantId->value
        );
    }

    public function testRejectsWhenAuthenticationTokenIsMissing(): void
    {
        $tokenStorage = $this->createMock(
            TokenStorageInterface::class
        );

        $tokenStorage
            ->method('getToken')
            ->willReturn(null);

        $this->expectException(
            AuthenticatedSyncTenantUnavailable::class
        );

        (new AuthenticatedSyncTenant(
            $tokenStorage
        ))->requireTenantId();
    }

    public function testRejectsWhenAuthenticatedPrincipalIsNotApplicationUser(): void
    {
        $principal = $this->createMock(
            \Symfony\Component\Security\Core\User\UserInterface::class
        );

        $token = $this->createMock(
            TokenInterface::class
        );

        $token
            ->method('getUser')
            ->willReturn($principal);

        $tokenStorage = $this->createMock(
            TokenStorageInterface::class
        );

        $tokenStorage
            ->method('getToken')
            ->willReturn($token);

        $this->expectException(
            AuthenticatedSyncTenantUnavailable::class
        );

        (new AuthenticatedSyncTenant(
            $tokenStorage
        ))->requireTenantId();
    }
}
