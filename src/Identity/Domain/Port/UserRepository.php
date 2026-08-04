<?php

declare(strict_types=1);

namespace App\Identity\Domain\Port;

use App\Identity\Domain\Model\Email;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Shared\Domain\Tenant\TenantId;

interface UserRepository
{
    public function findByTenantAndEmail(TenantId $tenantId, Email $email): ?User;

    public function save(User $user): void;
}
