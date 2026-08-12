<?php

declare(strict_types=1);

namespace App\Sync\Infrastructure\Entity;

use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\Evidence;
use App\Sync\Application\Port\SyncEntityGateway;
use App\Sync\Domain\Contract\SyncEntityState;
use App\Sync\Domain\Contract\SyncOperation;
use App\Sync\Domain\ValueObject\SyncEntityType;
use App\Sync\Domain\ValueObject\SyncOperationType;
use Doctrine\ORM\EntityManagerInterface;

final readonly class EvidenceSyncAdapter implements SyncEntityGateway
{
    public function __construct(
        private EntityManagerInterface $entityManager
    ) {}

    public function stateFor(
        SyncOperation $operation
    ): SyncEntityState {
        $this->assertSupported($operation);

        $evidence = $this->findEvidence($operation);

        if (null === $evidence) {
            return SyncEntityState::missing(
                $operation->tenantId(),
                $operation->entityId()
            );
        }

        return $this->stateFromEvidence(
            $operation,
            $evidence
        );
    }

    public function apply(
        SyncOperation $operation
    ): SyncEntityState {
        $this->assertSupported($operation);

        $evidence = $this->findEvidence($operation);

        if (null === $evidence) {
            throw new \LogicException(
                'No se puede actualizar una evidencia inexistente.'
            );
        }

        if (!$evidence->tenantId()->equals($operation->tenantId())) {
            throw new \LogicException(
                'La evidencia pertenece a otro tenant.'
            );
        }

        $payload = $operation->payload();

        $allowedKeys = [
            'title',
            'description',
            'evidenceDate',
        ];

        foreach (array_keys($payload) as $key) {
            if (
                !is_string($key)
                || !in_array($key, $allowedKeys, true)
            ) {
                throw new \InvalidArgumentException(
                    'El payload contiene un campo no soportado.'
                );
            }
        }

        $title = $evidence->title();
        $description = $evidence->description();
        $evidenceDate = $evidence->evidenceDate();

        if (array_key_exists('title', $payload)) {
            $candidate = $payload['title'];

            if (!is_string($candidate)) {
                throw new \InvalidArgumentException(
                    'El campo title debe ser string.'
                );
            }

            $title = $candidate;
        }

        if (array_key_exists('description', $payload)) {
            $candidate = $payload['description'];

            if (
                null !== $candidate
                && !is_string($candidate)
            ) {
                throw new \InvalidArgumentException(
                    'El campo description debe ser string o null.'
                );
            }

            $description = $candidate;
        }

        if (array_key_exists('evidenceDate', $payload)) {
            $candidate = $payload['evidenceDate'];

            if (!is_string($candidate)) {
                throw new \InvalidArgumentException(
                    'El campo evidenceDate debe ser string.'
                );
            }

            try {
                $evidenceDate = new \DateTimeImmutable(
                    $candidate
                );
            } catch (\Exception $exception) {
                throw new \InvalidArgumentException(
                    'El campo evidenceDate no contiene una fecha válida.',
                    previous: $exception
                );
            }
        }

        $evidence->updateContent(
            $title,
            $description,
            $evidenceDate
        );

        return $this->stateFromEvidence(
            $operation,
            $evidence
        );
    }

    private function findEvidence(
        SyncOperation $operation
    ): ?Evidence {
        $evidence = $this->entityManager->find(
            Evidence::class,
            $operation->entityId()
        );

        return $evidence instanceof Evidence
            ? $evidence
            : null;
    }

    private function stateFromEvidence(
        SyncOperation $operation,
        Evidence $evidence
    ): SyncEntityState {
        return new SyncEntityState(
            tenantId: $evidence->tenantId(),
            entityId: $operation->entityId(),
            version: $evidence->version(),
            exists: true
        );
    }

    private function assertSupported(
        SyncOperation $operation
    ): void {
        if (
            SyncEntityType::EVIDENCE
            !== $operation->entityType()
        ) {
            throw new \InvalidArgumentException(
                'EvidenceSyncAdapter únicamente soporta EVIDENCE.'
            );
        }

        if (
            SyncOperationType::UPDATE
            !== $operation->operationType()
        ) {
            throw new \InvalidArgumentException(
                'EvidenceSyncAdapter únicamente soporta UPDATE.'
            );
        }
    }
}
