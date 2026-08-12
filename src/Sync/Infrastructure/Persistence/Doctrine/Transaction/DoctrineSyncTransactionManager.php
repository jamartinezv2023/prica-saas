<?php

declare(strict_types=1);

namespace App\Sync\Infrastructure\Persistence\Doctrine\Transaction;

use App\Sync\Application\Port\SyncTransactionManager;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineSyncTransactionManager implements
    SyncTransactionManager
{
    public function __construct(
        private EntityManagerInterface $entityManager
    ) {}

    public function transactional(
        callable $operation
    ): mixed {
        return $this->entityManager->wrapInTransaction(
            $operation
        );
    }
}
