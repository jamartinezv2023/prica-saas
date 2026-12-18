<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine\Repository;

use App\Identity\Domain\Port\ApiAccessTokenRepository;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\ApiAccessToken;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineApiAccessTokenRepository implements ApiAccessTokenRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager
    ) {}

    public function findByHash(
        string $tokenHash
    ): ?ApiAccessToken {
        return $this->entityManager
            ->getRepository(ApiAccessToken::class)
            ->findOneBy([
                'tokenHash' => $tokenHash,
            ]);
    }

    public function save(
        ApiAccessToken $accessToken
    ): void {
        $this->entityManager->persist(
            $accessToken
        );

        $this->entityManager->flush();
    }
}
