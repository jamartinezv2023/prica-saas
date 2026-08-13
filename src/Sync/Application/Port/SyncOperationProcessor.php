<?php

declare(strict_types=1);

namespace App\Sync\Application\Port;

use App\Sync\Application\Result\SyncOperationResult;
use App\Sync\Domain\Contract\SyncOperation;

interface SyncOperationProcessor
{
    public function process(
        SyncOperation $operation
    ): SyncOperationResult;
}
