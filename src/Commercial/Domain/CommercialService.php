<?php

declare(strict_types=1);

namespace App\Commercial\Domain;

final class CommercialService
{
    private string $code;
    private string $name;
    private bool $active;

    public function __construct(string $code, string $name, bool $active = true)
    {
        $code = strtoupper(trim($code));
        $name = trim($name);
        if (!preg_match('/^[A-Z][A-Z0-9_]{1,49}$/D', $code)) {
            throw new \InvalidArgumentException('Invalid service code.');
        }
        if ($name === '' || mb_strlen($name) > 180) {
            throw new \InvalidArgumentException('Invalid service name.');
        }
        $this->code = $code;
        $this->name = $name;
        $this->active = $active;
    }

    public function code(): string
    {
        return $this->code;
    }
    public function name(): string
    {
        return $this->name;
    }
    public function active(): bool
    {
        return $this->active;
    }
}
