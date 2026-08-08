<?php

declare(strict_types=1);

namespace App\Sync\Domain\Registry;

use Symfony\Component\Uid\Uuid;

interface IdempotencyRegistry
{
    /**
     * @return non-empty-string|null
     */
    public function fingerprintFor(
        Uuid $operationId
    ): ?string;

    /**
     * @param non-empty-string $fingerprint
     */
    public function register(
        Uuid $operationId,
        string $fingerprint
    ): void;
}
