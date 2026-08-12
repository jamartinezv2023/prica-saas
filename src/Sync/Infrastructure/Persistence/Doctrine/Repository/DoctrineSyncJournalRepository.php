<?php

declare(strict_types=1);

namespace App\Sync\Infrastructure\Persistence\Doctrine\Repository;

use App\Sync\Domain\Journal\SyncJournalRepository;
use App\Sync\Infrastructure\Persistence\Doctrine\Entity\SyncJournalEntry;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

final readonly class DoctrineSyncJournalRepository implements
    SyncJournalRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager
    ) {}

    public function contains(
        Uuid $operationId
    ): bool {
        return null !== $this->entityManager->find(
            SyncJournalEntry::class,
            $operationId
        );
    }

    public function fingerprintFor(
        Uuid $operationId
    ): ?string {
        $entry = $this->entityManager->find(
            SyncJournalEntry::class,
            $operationId
        );

        if (!$entry instanceof SyncJournalEntry) {
            return null;
        }

        return $entry->fingerprint();
    }
}
