<?php

declare(strict_types=1);

namespace App\Sync\Infrastructure\Persistence\Doctrine\Repository;

use App\Sync\Application\Port\SyncChangeFeed;
use App\Sync\Domain\Pull\ServerChange;
use App\Sync\Domain\Pull\ServerCursor;
use App\Sync\Domain\ValueObject\SyncEntityType;
use App\Sync\Domain\ValueObject\SyncOperationType;
use App\Sync\Infrastructure\Persistence\Doctrine\Entity\SyncJournalEntry;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Types\UuidType;

final readonly class DoctrineSyncChangeFeed implements SyncChangeFeed
{
    public function __construct(
        private EntityManagerInterface $entityManager
    ) {}

    /**
     * @return list<ServerChange>
     */
    public function changesAfter(
        ServerCursor $cursor,
        int $limit
    ): array {
        $entries = $this->entityManager
            ->createQueryBuilder()
            ->select('entry')
            ->from(
                SyncJournalEntry::class,
                'entry'
            )
            ->where('entry.tenantId = :tenantId')
            ->andWhere('entry.serverSequence > :position')
            ->andWhere('entry.serverVersion IS NOT NULL')
            ->andWhere('entry.decision = :decision')
            ->setParameter(
                'tenantId',
                $cursor->tenantId(),
                UuidType::NAME
            )
            ->setParameter(
                'position',
                $cursor->position()
            )
            ->setParameter(
                'decision',
                'APPLY'
            )
            ->orderBy(
                'entry.serverSequence',
                'ASC'
            )
            ->setMaxResults(
                $limit
            )
            ->getQuery()
            ->getResult();

        $changes = [];

        foreach ($entries as $entry) {
            if (!$entry instanceof SyncJournalEntry) {
                throw new \LogicException(
                    'Doctrine devolvió una entrada inesperada.'
                );
            }

            $serverSequence = $entry->serverSequence();
            $serverVersion = $entry->serverVersion();

            if (
                null === $serverSequence
                || null === $serverVersion
            ) {
                throw new \LogicException(
                    'Una entrada publicable requiere '
                    . 'server sequence y server version.'
                );
            }

            $changes[] = new ServerChange(
                position: $serverSequence,
                tenantId: $entry->tenantId(),
                operationId: $entry->operationId(),
                entityType: SyncEntityType::from(
                    $entry->entityType()
                ),
                entityId: $entry->entityId(),
                operationType: SyncOperationType::from(
                    $entry->operationType()
                ),
                serverVersion: $serverVersion,
                payload: $entry->payload(),
                processedAt: $entry->processedAt()
            );
        }

        return $changes;
    }
}
