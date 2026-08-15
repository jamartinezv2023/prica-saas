<?php

declare(strict_types=1);

namespace App\Sync\Application\Service;

use App\Sync\Application\Port\SyncChangeFeed;
use App\Sync\Domain\Pull\PullSyncRequest;
use App\Sync\Domain\Pull\PullSyncResult;

final readonly class PullSyncService
{
    public function __construct(
        private SyncChangeFeed $changeFeed
    ) {}

    public function pull(
        PullSyncRequest $request
    ): PullSyncResult {
        $changes = $this->changeFeed->changesAfter(
            $request->cursor(),
            $request->limit()
        );

        return new PullSyncResult(
            $request->cursor(),
            $changes
        );
    }
}
