<?php

declare(strict_types=1);

namespace App\Shared\Domain\Tenant;

use Symfony\Component\Uid\Uuid;

final readonly class TenantId
{
    public function __construct(public string $value)
    {
        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException('El identificador del tenant no es válido.');
        }
    }

    public static function new(): self
    {
        return new self(Uuid::v7()->toRfc4122());
    }
}
