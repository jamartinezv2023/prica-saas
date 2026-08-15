<?php

declare(strict_types=1);

namespace App\Sync\Application\Port;

use App\Sync\Domain\Pull\ServerChange;
use App\Sync\Domain\Pull\ServerCursor;

interface SyncChangeFeed
{
    /**
     * @return list<ServerChange>
     */
    public function changesAfter(
        ServerCursor $cursor,
        int $limit
    ): array;
}
