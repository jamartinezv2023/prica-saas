<?php

declare(strict_types=1);

namespace App\Identity\Domain\Port;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\ApiAccessToken;

interface ApiAccessTokenRepository
{
    public function findByHash(
        string $tokenHash
    ): ?ApiAccessToken;

    public function save(
        ApiAccessToken $accessToken
    ): void;
}
