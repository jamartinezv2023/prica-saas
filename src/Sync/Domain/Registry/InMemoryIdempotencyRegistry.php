<?php

declare(strict_types=1);

namespace App\Sync\Domain\Registry;

use Symfony\Component\Uid\Uuid;

final class InMemoryIdempotencyRegistry implements
    IdempotencyRegistry
{
    /**
     * @var array<string, non-empty-string>
     */
    private array $fingerprints = [];

    public function fingerprintFor(
        Uuid $operationId
    ): ?string {
        return $this->fingerprints[
            $operationId->toRfc4122()
        ] ?? null;
    }

    public function register(
        Uuid $operationId,
        string $fingerprint
    ): void {
        if ('' === trim($fingerprint)) {
            throw new \InvalidArgumentException(
                'El fingerprint no puede estar vacío.'
            );
        }

        $key = $operationId->toRfc4122();

        if (isset($this->fingerprints[$key])) {
            if ($this->fingerprints[$key] !== $fingerprint) {
                throw new \LogicException(
                    'La operationId ya está registrada '
                    . 'con otro fingerprint.'
                );
            }

            return;
        }

        $this->fingerprints[$key] = $fingerprint;
    }

    public function count(): int
    {
        return count(
            $this->fingerprints
        );
    }
}
