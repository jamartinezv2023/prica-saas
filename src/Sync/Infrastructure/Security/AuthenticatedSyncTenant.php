<?php

declare(strict_types=1);

namespace App\Sync\Infrastructure\Security;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Shared\Domain\Tenant\TenantId;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

final readonly class AuthenticatedSyncTenant
{
    public function __construct(
        private TokenStorageInterface $tokenStorage
    ) {}

    public function requireTenantId(): TenantId
    {
        $user = $this->tokenStorage
            ->getToken()
            ?->getUser();

        if (!$user instanceof User) {
            throw new AuthenticatedSyncTenantUnavailable();
        }

        return new TenantId(
            $user->tenantId()->toRfc4122()
        );
    }
}
