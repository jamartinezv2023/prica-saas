<?php

declare(strict_types=1);

namespace App\Sync\Domain\Pull;

use Symfony\Component\Uid\Uuid;

final readonly class ServerCursor implements \JsonSerializable
{
    public function __construct(
        private Uuid $tenantId,
        private int $position
    ) {
        if ($position < 0) {
            throw new \InvalidArgumentException(
                'La posición del cursor servidor no puede ser negativa.'
            );
        }
    }

    public static function initial(
        Uuid $tenantId
    ): self {
        return new self(
            $tenantId,
            0
        );
    }

    public function tenantId(): Uuid
    {
        return $this->tenantId;
    }

    public function position(): int
    {
        return $this->position;
    }

    public function isInitial(): bool
    {
        return 0 === $this->position;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'tenantId' => $this->tenantId->toRfc4122(),
            'position' => $this->position,
        ];
    }
}
