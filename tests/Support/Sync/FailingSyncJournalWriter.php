<?php

declare(strict_types=1);

namespace App\Tests\Support\Sync;

use App\Sync\Application\Port\SyncJournalWriter;
use App\Sync\Infrastructure\Persistence\Doctrine\Entity\SyncJournalEntry;

final class FailingSyncJournalWriter implements SyncJournalWriter
{
    public function save(
        SyncJournalEntry $entry
    ): void {
        throw new \RuntimeException(
            'Fallo deliberado del journal para probar rollback.'
        );
    }
}
