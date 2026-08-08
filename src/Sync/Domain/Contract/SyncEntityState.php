<?php

declare(strict_types=1);

namespace App\Sync\Domain\Contract;

use Symfony\Component\Uid\Uuid;

final readonly class SyncEntityState
{
    public function __construct(
        private Uuid $tenantId,
        private Uuid $entityId,
        private int $version,
        private bool $exists,
        private bool $deleted = false
    ) {
        if ($this->version < 0) {
            throw new \InvalidArgumentException(
                'La versión del estado no puede ser negativa.'
            );
        }

        if (!$this->exists && $this->deleted) {
            throw new \InvalidArgumentException(
                'Una entidad inexistente no puede marcarse como eliminada.'
            );
        }
    }

    public static function missing(
        Uuid $tenantId,
        Uuid $entityId
    ): self {
        return new self(
            tenantId: $tenantId,
            entityId: $entityId,
            version: 0,
            exists: false
        );
    }

    public function tenantId(): Uuid
    {
        return $this->tenantId;
    }

    public function entityId(): Uuid
    {
        return $this->entityId;
    }

    public function version(): int
    {
        return $this->version;
    }

    public function exists(): bool
    {
        return $this->exists;
    }

    public function deleted(): bool
    {
        return $this->deleted;
    }
}
