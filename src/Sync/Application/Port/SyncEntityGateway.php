<?php

declare(strict_types=1);

namespace App\Sync\Application\Port;

use App\Sync\Domain\Contract\SyncEntityState;
use App\Sync\Domain\Contract\SyncOperation;

interface SyncEntityGateway
{
    public function stateFor(
        SyncOperation $operation
    ): SyncEntityState;

    public function apply(
        SyncOperation $operation
    ): SyncEntityState;
}
