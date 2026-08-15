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
        $sequence = $this
            ->entityManager
            ->getConnection()
            ->fetchOne(
                'SELECT NEXT VALUE FOR prica_sync_server_sequence'
            );

        if (!is_int($sequence) && !is_string($sequence)) {
            throw new \RuntimeException(
                'MariaDB no devolvió una secuencia servidor válida.'
            );
        }

        if (!ctype_digit((string) $sequence)) {
            throw new \RuntimeException(
                'La secuencia servidor recuperada no es numérica.'
            );
        }

        $serverSequence = (int) $sequence;

        if ($serverSequence <= 0) {
            throw new \RuntimeException(
                'MariaDB devolvió una secuencia servidor no positiva.'
            );
        }

        $entry->assignServerSequence(
            $serverSequence
        );

        $this->entityManager->persist(
            $entry
        );
    }
}
