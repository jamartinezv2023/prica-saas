<?php

declare(strict_types=1);

namespace App\Sync\Domain\Contract;

use App\Sync\Domain\ValueObject\SyncStatus;
use Symfony\Component\Uid\Uuid;

final readonly class SyncResult implements \JsonSerializable
{
    /**
     * @var array<string, SyncStatus>
     */
    private array $operationStatuses;

    /**
     * @var list<SyncConflict>
     */
    private array $conflicts;

    /**
     * @param array<string, SyncStatus> $operationStatuses
     * @param list<SyncConflict>        $conflicts
     */
    public function __construct(
        private Uuid $envelopeId,
        private SyncCursor $cursor,
        array $operationStatuses,
        array $conflicts,
        private \DateTimeImmutable $processedAt
    ) {
        if ([] === $operationStatuses) {
            throw new \InvalidArgumentException(
                'SyncResult debe contener al menos un estado.'
            );
        }

        if (!array_is_list($conflicts)) {
            throw new \InvalidArgumentException(
                'Los conflictos deben formar una lista.'
            );
        }

        foreach ($operationStatuses as $operationId => $status) {
            try {
                Uuid::fromString(
                    $operationId
                );
            } catch (\InvalidArgumentException) {
                throw new \InvalidArgumentException(
                    sprintf(
                        'Identificador de operación inválido: %s',
                        $operationId
                    )
                );
            }

            if (!$status instanceof SyncStatus) {
                throw new \InvalidArgumentException(
                    'Todos los estados deben ser SyncStatus.'
                );
            }
        }

        foreach ($conflicts as $conflict) {
            $operationId = $conflict
                ->operationId()
                ->toRfc4122();

            if (!isset($operationStatuses[$operationId])) {
                throw new \InvalidArgumentException(
                    'Existe un conflicto para una operación desconocida.'
                );
            }

            if (
                SyncStatus::CONFLICT
                !== $operationStatuses[$operationId]
            ) {
                throw new \InvalidArgumentException(
                    'Una operación con conflicto debe tener estado CONFLICT.'
                );
            }
        }

        $this->operationStatuses = $operationStatuses;
        $this->conflicts = $conflicts;
    }

    public function envelopeId(): Uuid
    {
        return $this->envelopeId;
    }

    public function cursor(): SyncCursor
    {
        return $this->cursor;
    }

    public function statusFor(
        Uuid $operationId
    ): ?SyncStatus {
        return $this->operationStatuses[
            $operationId->toRfc4122()
        ] ?? null;
    }

    /**
     * @return array<string, SyncStatus>
     */
    public function operationStatuses(): array
    {
        return $this->operationStatuses;
    }

    /**
     * @return list<SyncConflict>
     */
    public function conflicts(): array
    {
        return $this->conflicts;
    }

    public function processedAt(): \DateTimeImmutable
    {
        return $this->processedAt;
    }

    public function acceptedCount(): int
    {
        return $this->countStatus(
            SyncStatus::ACCEPTED
        );
    }

    public function rejectedCount(): int
    {
        return $this->countStatus(
            SyncStatus::REJECTED
        );
    }

    public function pendingCount(): int
    {
        return $this->countStatus(
            SyncStatus::PENDING
        );
    }

    public function conflictCount(): int
    {
        return $this->countStatus(
            SyncStatus::CONFLICT
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        $statuses = $this->operationStatuses;

        ksort(
            $statuses,
            SORT_STRING
        );

        return [
            'envelopeId' => $this->envelopeId->toRfc4122(),
            'cursor' => $this->cursor->jsonSerialize(),
            'operationStatuses' => array_map(
                static fn(SyncStatus $status): string =>
                    $status->value,
                $statuses
            ),
            'conflicts' => array_map(
                static fn(SyncConflict $conflict): array =>
                    $conflict->jsonSerialize(),
                $this->conflicts
            ),
            'processedAt' => $this->processedAt
                ->setTimezone(
                    new \DateTimeZone('UTC')
                )
                ->format('Y-m-d\TH:i:s.u\Z'),
        ];
    }

    private function countStatus(
        SyncStatus $expected
    ): int {
        $count = 0;

        foreach ($this->operationStatuses as $status) {
            if ($expected === $status) {
                ++$count;
            }
        }

        return $count;
    }
}
