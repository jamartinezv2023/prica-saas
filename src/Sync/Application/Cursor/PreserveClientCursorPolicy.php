<?php

declare(strict_types=1);

namespace App\Sync\Application\Cursor;

use App\Sync\Application\Port\SyncCursorPolicy;
use App\Sync\Domain\Contract\SyncCursor;
use App\Sync\Domain\Contract\SyncEnvelope;

final readonly class PreserveClientCursorPolicy implements
    SyncCursorPolicy
{
    public function cursorFor(
        SyncEnvelope $envelope
    ): SyncCursor {
        return $envelope->clientCursor()
            ?? SyncCursor::initial(
                $envelope->tenantId(),
                $envelope->deviceId()
            );
    }
}
