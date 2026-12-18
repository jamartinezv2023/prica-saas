<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'api_access_tokens')]
#[ORM\Index(
    name: 'idx_api_access_token_user',
    columns: ['user_id']
)]
final class ApiAccessToken
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(
        name: 'user_id',
        referencedColumnName: 'id',
        nullable: false,
        onDelete: 'CASCADE'
    )]
    private User $user;

    #[ORM\Column(
        name: 'token_hash',
        length: 64,
        unique: true
    )]
    private string $tokenHash;

    #[ORM\Column(
        name: 'created_at',
        type: 'datetime_immutable'
    )]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(
        name: 'expires_at',
        type: 'datetime_immutable'
    )]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(
        name: 'revoked_at',
        type: 'datetime_immutable',
        nullable: true
    )]
    private ?\DateTimeImmutable $revokedAt = null;

    public function __construct(
        User $user,
        string $tokenHash,
        \DateTimeImmutable $createdAt,
        \DateTimeImmutable $expiresAt
    ) {
        if (1 !== preg_match('/^[a-f0-9]{64}$/', $tokenHash)) {
            throw new \InvalidArgumentException(
                'El hash del token debe ser SHA-256 hexadecimal.'
            );
        }

        if ($expiresAt <= $createdAt) {
            throw new \InvalidArgumentException(
                'La expiración debe ser posterior a la creación.'
            );
        }

        $this->id = Uuid::v7();
        $this->user = $user;
        $this->tokenHash = $tokenHash;
        $this->createdAt = $createdAt;
        $this->expiresAt = $expiresAt;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function user(): User
    {
        return $this->user;
    }

    public function tokenHash(): string
    {
        return $this->tokenHash;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function expiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function revokedAt(): ?\DateTimeImmutable
    {
        return $this->revokedAt;
    }

    public function revoke(
        \DateTimeImmutable $revokedAt
    ): void {
        if ($revokedAt < $this->createdAt) {
            throw new \InvalidArgumentException(
                'La revocación no puede preceder a la creación.'
            );
        }

        $this->revokedAt ??= $revokedAt;
    }

    public function isUsableAt(
        \DateTimeImmutable $at
    ): bool {
        return null === $this->revokedAt
            && $at >= $this->createdAt
            && $at < $this->expiresAt;
    }

    public static function hash(
        string $plainToken
    ): string {
        if ('' === $plainToken) {
            throw new \InvalidArgumentException(
                'El token no puede estar vacío.'
            );
        }

        return hash(
            'sha256',
            $plainToken
        );
    }
}
