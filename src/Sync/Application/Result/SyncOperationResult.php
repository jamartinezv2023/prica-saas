<?php

declare(strict_types=1);

namespace App\Sync\Application\Result;

use App\Sync\Domain\ValueObject\SyncDecisionType;
use App\Sync\Domain\ValueObject\SyncRejectionReason;

final readonly class SyncOperationResult
{
    public function __construct(
        private SyncDecisionType $decision,
        private ?SyncRejectionReason $reason,
        private ?int $serverVersion
    ) {
        if (
            null !== $this->serverVersion
            && $this->serverVersion < 0
        ) {
            throw new \InvalidArgumentException(
                'La versión del servidor no puede ser negativa.'
            );
        }

        if (
            SyncDecisionType::REJECT === $this->decision
            && null === $this->reason
        ) {
            throw new \InvalidArgumentException(
                'Una operación rechazada debe indicar su causa.'
            );
        }

        if (
            SyncDecisionType::REJECT !== $this->decision
            && null !== $this->reason
        ) {
            throw new \InvalidArgumentException(
                'Solo una operación rechazada puede indicar una causa.'
            );
        }
    }

    public function decision(): SyncDecisionType
    {
        return $this->decision;
    }

    public function reason(): ?SyncRejectionReason
    {
        return $this->reason;
    }

    public function serverVersion(): ?int
    {
        return $this->serverVersion;
    }

    public function wasApplied(): bool
    {
        return SyncDecisionType::APPLY
            === $this->decision;
    }

    public function wasRejected(): bool
    {
        return SyncDecisionType::REJECT
            === $this->decision;
    }
}
