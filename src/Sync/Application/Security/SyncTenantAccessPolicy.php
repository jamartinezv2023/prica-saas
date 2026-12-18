<?php

declare(strict_types=1);

namespace App\Sync\Application\Security;

use App\Shared\Domain\Tenant\TenantId;

final readonly class SyncTenantAccessPolicy
{
    public function assertAuthorized(
        TenantId $authenticatedTenantId,
        TenantId $requestedTenantId,
        TenantId $envelopeTenantId
    ): void {
        if (
            $authenticatedTenantId->value !== $requestedTenantId->value
            || $authenticatedTenantId->value !== $envelopeTenantId->value
        ) {
            throw new SyncTenantAccessDenied();
        }
    }
}
