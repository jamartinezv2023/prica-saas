<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Tenant;

use App\Shared\Domain\Tenant\TenantId;

final class TenantContext
{
    private ?TenantId $tenantId = null;

    public function set(TenantId $tenantId): void
    {
        $this->tenantId = $tenantId;
    }

    public function requireTenantId(): TenantId
    {
        return $this->tenantId
            ?? throw new \LogicException('No se resolvió el tenant de la solicitud.');
    }
}
