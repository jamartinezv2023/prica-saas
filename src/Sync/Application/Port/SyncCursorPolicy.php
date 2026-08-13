<?php

declare(strict_types=1);

namespace App\Sync\Application\Port;

use App\Sync\Domain\Contract\SyncCursor;
use App\Sync\Domain\Contract\SyncEnvelope;

interface SyncCursorPolicy
{
    public function cursorFor(
        SyncEnvelope $envelope
    ): SyncCursor;
}
