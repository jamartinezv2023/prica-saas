<?php

declare(strict_types=1);

namespace App\Commercial\Domain;

final class CommercialPlan
{
    private string $code;
    private string $name;
    private string $currency;
    private int $priceMinor;
    private string $billingPeriod;
    /** @var array<string, PlanService> */
    private array $services = [];

    public function __construct(string $code, string $name, string $currency, int $priceMinor, string $billingPeriod)
    {
        $code = strtoupper(trim($code));
        $name = trim($name);
        $currency = strtoupper(trim($currency));
        $billingPeriod = strtoupper(trim($billingPeriod));
        if (!preg_match('/^[A-Z][A-Z0-9_]{1,49}$/D', $code)) {
            throw new \InvalidArgumentException('Invalid plan code.');
        }
        if ($name === '' || mb_strlen($name) > 180) {
            throw new \InvalidArgumentException('Invalid plan name.');
        }
        if (!preg_match('/^[A-Z]{3}$/D', $currency)) {
            throw new \InvalidArgumentException('Invalid currency format.');
        }
        if ($priceMinor < 0) {
            throw new \InvalidArgumentException('Negative price.');
        }
        if (!in_array($billingPeriod, ['MONTHLY', 'YEARLY', 'ONE_TIME'], true)) {
            throw new \InvalidArgumentException('Invalid billing period.');
        }
        $this->code = $code;
        $this->name = $name;
        $this->currency = $currency;
        $this->priceMinor = $priceMinor;
        $this->billingPeriod = $billingPeriod;
    }

    public function addService(CommercialService $service, ?int $limit = null): void
    {
        if (!$service->active()) {
            throw new \DomainException('Inactive service.');
        }
        if (isset($this->services[$service->code()])) {
            throw new \DomainException('Duplicate service in plan.');
        }
        $this->services[$service->code()] = new PlanService($service, $limit);
    }

    public function code(): string
    {
        return $this->code;
    }
    public function name(): string
    {
        return $this->name;
    }
    public function currency(): string
    {
        return $this->currency;
    }
    public function priceMinor(): int
    {
        return $this->priceMinor;
    }
    public function billingPeriod(): string
    {
        return $this->billingPeriod;
    }
    /** @return array<string, PlanService> */
    public function services(): array
    {
        return $this->services;
    }
}
