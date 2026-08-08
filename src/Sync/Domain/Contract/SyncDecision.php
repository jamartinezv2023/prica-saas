<?php

declare(strict_types=1);

namespace App\Sync\Domain\Contract;

use App\Sync\Domain\ValueObject\SyncDecisionType;
use App\Sync\Domain\ValueObject\SyncRejectionReason;

final readonly class SyncDecision implements \JsonSerializable
{
    private function __construct(
        private SyncDecisionType $type,
        private ?SyncRejectionReason $reason,
        private ?int $serverVersion
    ) {
        if (
            SyncDecisionType::REJECT === $this->type
            && null === $this->reason
        ) {
            throw new \InvalidArgumentException(
                'Una decisión REJECT debe indicar la causa.'
            );
        }

        if (
            SyncDecisionType::REJECT !== $this->type
            && null !== $this->reason
        ) {
            throw new \InvalidArgumentException(
                'Solo REJECT puede contener una causa de rechazo.'
            );
        }

        if (
            null !== $this->serverVersion
            && $this->serverVersion < 0
        ) {
            throw new \InvalidArgumentException(
                'La versión del servidor no puede ser negativa.'
            );
        }
    }

    public static function apply(
        int $serverVersion
    ): self {
        return new self(
            SyncDecisionType::APPLY,
            null,
            $serverVersion
        );
    }

    public static function alreadyProcessed(
        ?int $serverVersion = null
    ): self {
        return new self(
            SyncDecisionType::ALREADY_PROCESSED,
            null,
            $serverVersion
        );
    }

    public static function alreadyApplied(
        ?int $serverVersion = null
    ): self {
        return new self(
            SyncDecisionType::ALREADY_APPLIED,
            null,
            $serverVersion
        );
    }

    public static function reject(
        SyncRejectionReason $reason,
        ?int $serverVersion = null
    ): self {
        return new self(
            SyncDecisionType::REJECT,
            $reason,
            $serverVersion
        );
    }

    public function type(): SyncDecisionType
    {
        return $this->type;
    }

    public function reason(): ?SyncRejectionReason
    {
        return $this->reason;
    }

    public function serverVersion(): ?int
    {
        return $this->serverVersion;
    }

    public function shouldApply(): bool
    {
        return SyncDecisionType::APPLY === $this->type;
    }

    public function isRejected(): bool
    {
        return SyncDecisionType::REJECT === $this->type;
    }

    /**
     * @return array<string, int|string|null>
     */
    public function jsonSerialize(): array
    {
        return [
            'type' => $this->type->value,
            'reason' => $this->reason?->value,
            'serverVersion' => $this->serverVersion,
        ];
    }
}
