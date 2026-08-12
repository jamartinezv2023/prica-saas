<?php

declare(strict_types=1);

namespace App\Sync\Application\Port;

use App\Sync\Infrastructure\Persistence\Doctrine\Entity\SyncJournalEntry;

interface SyncJournalWriter
{
    public function save(
        SyncJournalEntry $entry
    ): void;
}
