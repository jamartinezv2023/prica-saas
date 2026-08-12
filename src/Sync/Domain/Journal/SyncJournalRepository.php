<?php

declare(strict_types=1);

namespace App\Sync\Domain\Journal;

use Symfony\Component\Uid\Uuid;

interface SyncJournalRepository
{
    public function contains(
        Uuid $operationId
    ): bool;

    /**
     * @return non-empty-string|null
     */
    public function fingerprintFor(
        Uuid $operationId
    ): ?string;
}
