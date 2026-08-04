<?php

declare(strict_types=1);

namespace App\Identity\Domain\Model;

final readonly class Email
{
    public string $value;

    public function __construct(string $value)
    {
        $normalized = mb_strtolower(trim($value));

        if (!filter_var($normalized, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('La dirección de correo no es válida.');
        }

        $this->value = $normalized;
    }
}
