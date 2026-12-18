<?php

declare(strict_types=1);

namespace App\Sync\Application\Security;

final class SyncTenantAccessDenied extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct(
            'La identidad autenticada no está autorizada para el tenant solicitado.'
        );
    }
}
