<?php

declare(strict_types=1);

namespace App\Sync\Infrastructure\Security;

final class AuthenticatedSyncTenantUnavailable extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct(
            'No fue posible resolver el tenant de la identidad autenticada.'
        );
    }
}
