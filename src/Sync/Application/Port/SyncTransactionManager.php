<?php

declare(strict_types=1);

namespace App\Sync\Application\Port;

interface SyncTransactionManager
{
    /**
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    public function transactional(
        callable $operation
    ): mixed;
}
