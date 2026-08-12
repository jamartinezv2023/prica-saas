<?php

declare(strict_types=1);

namespace App\Sync\Infrastructure\Persistence\Doctrine\Registry;

use App\Sync\Domain\Registry\IdempotencyRegistry;
use App\Sync\Infrastructure\Persistence\Doctrine\Entity\SyncJournalEntry;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

final readonly class DoctrineIdempotencyRegistry implements
    IdempotencyRegistry
{
    public function __construct(
        private EntityManagerInterface $entityManager
    ) {}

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

    public function register(
        Uuid $operationId,
        string $fingerprint
    ): void {
        $fingerprint = mb_strtolower(
            trim($fingerprint)
        );

        if (
            1 !== preg_match(
                '/^[a-f0-9]{64}$/',
                $fingerprint
            )
        ) {
            throw new \InvalidArgumentException(
                'El fingerprint debe ser SHA-256 hexadecimal.'
            );
        }

        $existing = $this->fingerprintFor(
            $operationId
        );

        if (null === $existing) {
            throw new \LogicException(
                'La operación debe persistirse en el journal '
                . 'antes de registrarse como idempotente.'
            );
        }

        if ($existing !== $fingerprint) {
            throw new \LogicException(
                'La operationId ya está asociada '
                . 'a otro fingerprint.'
            );
        }
    }
}
