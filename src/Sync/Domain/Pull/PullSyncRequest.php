<?php

declare(strict_types=1);

namespace App\Sync\Domain\Pull;

use Symfony\Component\Uid\Uuid;

final readonly class PullSyncRequest
{
    public function __construct(
        private Uuid $tenantId,
        private ServerCursor $cursor,
        private int $limit
    ) {
        if (!$cursor->tenantId()->equals($tenantId)) {
            throw new \InvalidArgumentException(
                'El cursor pull pertenece a otro tenant.'
            );
        }

        if ($limit <= 0) {
            throw new \InvalidArgumentException(
                'El límite pull debe ser mayor que cero.'
            );
        }

        if ($limit > 500) {
            throw new \InvalidArgumentException(
                'El límite pull no puede superar 500 cambios.'
            );
        }
    }

    public function tenantId(): Uuid
    {
        return $this->tenantId;
    }

    public function cursor(): ServerCursor
    {
        return $this->cursor;
    }

    public function limit(): int
    {
        return $this->limit;
    }
}
