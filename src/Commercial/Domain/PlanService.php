<?php

declare(strict_types=1);

namespace App\Commercial\Domain;

final class PlanService
{
    public function __construct(
        private readonly CommercialService $service,
        private readonly ?int $limit = null
    ) {
        if ($limit !== null && $limit < 1) {
            throw new \InvalidArgumentException('Service limit must be positive or null.');
        }
    }

    public function service(): CommercialService
    {
        return $this->service;
    }
    public function limit(): ?int
    {
        return $this->limit;
    }
}
