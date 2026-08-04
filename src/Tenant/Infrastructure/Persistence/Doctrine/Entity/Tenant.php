<?php

declare(strict_types=1);

namespace App\Tenant\Infrastructure\Persistence\Doctrine\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'tenants')]
#[ORM\UniqueConstraint(
    name: 'uq_tenant_slug',
    columns: ['slug']
)]
final class Tenant
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 100)]
    private string $slug;

    #[ORM\Column(length: 180)]
    private string $name;

    #[ORM\Column(
        length: 30,
        columnDefinition: "ENUM(
            'TRIAL',
            'ACTIVE',
            'SUSPENDED',
            'CANCELLED'
        ) NOT NULL DEFAULT 'TRIAL'"
    )]
    private string $status = 'TRIAL';

    #[ORM\Column(
        name: 'plan_code',
        length: 50,
        options: ['default' => 'BASIC'],
        columnDefinition: "VARCHAR(50) NOT NULL DEFAULT 'BASIC'"
    )]
    private string $planCode = 'BASIC';

    #[ORM\Column(
        name: 'created_at',
        type: 'datetime_immutable',
        columnDefinition: 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP'
    )]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(
        name: 'updated_at',
        type: 'datetime_immutable',
        nullable: true,
        columnDefinition: 'DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP'
    )]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $slug,
        string $name,
        string $planCode = 'BASIC'
    ) {
        $this->id = Uuid::v7();
        $this->slug = mb_strtolower(trim($slug));
        $this->name = trim($name);
        $this->planCode = strtoupper(trim($planCode));
        $this->createdAt = new \DateTimeImmutable();
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function slug(): string
    {
        return $this->slug;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function planCode(): string
    {
        return $this->planCode;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function rename(string $name): void
    {
        $name = trim($name);

        if ($name === '') {
            throw new \InvalidArgumentException(
                'El nombre del tenant no puede estar vacío.'
            );
        }

        $this->name = $name;
        $this->touch();
    }

    public function changePlan(string $planCode): void
    {
        $planCode = strtoupper(trim($planCode));

        if ($planCode === '') {
            throw new \InvalidArgumentException(
                'El código del plan no puede estar vacío.'
            );
        }

        $this->planCode = $planCode;
        $this->touch();
    }

    public function activate(): void
    {
        $this->status = 'ACTIVE';
        $this->touch();
    }

    public function suspend(): void
    {
        $this->status = 'SUSPENDED';
        $this->touch();
    }

    public function cancel(): void
    {
        $this->status = 'CANCELLED';
        $this->touch();
    }

    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
