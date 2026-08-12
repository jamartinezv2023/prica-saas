<?php

declare(strict_types=1);

namespace App\Sync\Infrastructure\Persistence\Doctrine\Repository;

use App\Sync\Application\Port\SyncJournalWriter as SyncJournalWriterPort;
use App\Sync\Infrastructure\Persistence\Doctrine\Entity\SyncJournalEntry;
use Doctrine\ORM\EntityManagerInterface;

final readonly class SyncJournalWriter implements SyncJournalWriterPort
{
    public function __construct(
        private EntityManagerInterface $entityManager
    ) {}

    public function save(
        SyncJournalEntry $entry
    ): void {
        $this->entityManager->persist($entry);
    }
}
