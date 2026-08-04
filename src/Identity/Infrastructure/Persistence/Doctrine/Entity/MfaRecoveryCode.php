<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine\Entity;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'mfa_recovery_codes')]
#[ORM\UniqueConstraint(
    name: 'uq_mfa_code',
    columns: ['user_id', 'code_hash']
)]
#[ORM\Index(
    name: 'fk_mfa_code_tenant',
    columns: ['tenant_id']
)]
final class MfaRecoveryCode
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(
        type: 'bigint',
        options: ['unsigned' => true]
    )]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(
        name: 'tenant_id',
        referencedColumnName: 'id',
        nullable: false
    )]
    private Tenant $tenant;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(
        name: 'user_id',
        referencedColumnName: 'id',
        nullable: false,
        onDelete: 'CASCADE'
    )]
    private User $user;

    /**
     * @var non-empty-string
     */
    #[Assert\Regex(
        pattern: '/^[a-f0-9]{64}$/',
        message: 'El hash debe ser SHA-256 hexadecimal.'
    )]
    #[ORM\Column(
        name: 'code_hash',
        length: 64,
        options: ['fixed' => true],
        columnDefinition: 'CHAR(64) NOT NULL'
    )]
    private string $codeHash;

    #[ORM\Column(
        name: 'used_at',
        type: 'datetime_immutable',
        nullable: true
    )]
    private ?\DateTimeImmutable $usedAt = null;

    #[ORM\Column(
        name: 'created_at',
        type: 'datetime_immutable',
        columnDefinition: 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP'
    )]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        Tenant $tenant,
        User $user,
        string $codeHash
    ) {
        if (!$user->tenantId()->equals($tenant->id())) {
            throw new \InvalidArgumentException(
                'El usuario y el código deben pertenecer al mismo tenant.'
            );
        }

        $codeHash = mb_strtolower(trim($codeHash));

        if (1 !== preg_match('/^[a-f0-9]{64}$/', $codeHash)) {
            throw new \InvalidArgumentException(
                'El código de recuperación debe estar cifrado con SHA-256.'
            );
        }

        $this->tenant = $tenant;
        $this->user = $user;
        $this->codeHash = $codeHash;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function tenant(): Tenant
    {
        return $this->tenant;
    }

    public function user(): User
    {
        return $this->user;
    }

    /**
     * @return non-empty-string
     */
    public function codeHash(): string
    {
        return $this->codeHash;
    }

    public function usedAt(): ?\DateTimeImmutable
    {
        return $this->usedAt;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isUsed(): bool
    {
        return null !== $this->usedAt;
    }

    public function markAsUsed(): void
    {
        if ($this->isUsed()) {
            throw new \DomainException(
                'El código de recuperación ya fue utilizado.'
            );
        }

        $this->usedAt = new \DateTimeImmutable();
    }
}
