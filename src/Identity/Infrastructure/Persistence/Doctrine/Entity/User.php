<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'users')]
#[ORM\UniqueConstraint(
    name: 'uq_user_tenant_email',
    columns: ['tenant_id', 'email']
)]
final class User implements
    UserInterface,
    PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\Column(name: 'tenant_id', type: 'uuid')]
    private Uuid $tenantId;

    /**
     * @var non-empty-string
     */
    #[ORM\Column(length: 190)]
    private string $email;

    #[ORM\Column(name: 'password_hash', length: 255)]
    private string $passwordHash;

    /**
     * @var list<string>
     */
    #[ORM\Column(type: 'json')]
    private array $roles = ['ROLE_USER'];

    #[ORM\Column(name: 'mfa_enabled')]
    private bool $mfaEnabled = false;

    #[ORM\Column(
        name: 'totp_secret_encrypted',
        length: 500,
        nullable: true
    )]
    private ?string $totpSecretEncrypted = null;

    #[ORM\Column(name: 'must_change_password')]
    private bool $mustChangePassword = true;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        Uuid $tenantId,
        string $email,
        string $passwordHash
    ) {
        $email = mb_strtolower(trim($email));
        $passwordHash = trim($passwordHash);

        if ($email === '') {
            throw new \InvalidArgumentException(
                'El correo electrónico no puede estar vacío.'
            );
        }

        if (false === filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException(
                'El correo electrónico no tiene un formato válido.'
            );
        }

        if ($passwordHash === '') {
            throw new \InvalidArgumentException(
                'La contraseña cifrada no puede estar vacía.'
            );
        }

        $this->id = Uuid::v7();
        $this->tenantId = $tenantId;
        $this->email = $email;
        $this->passwordHash = $passwordHash;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function tenantId(): Uuid
    {
        return $this->tenantId;
    }

    /**
     * @return non-empty-string
     */
    public function email(): string
    {
        return $this->email;
    }

    /**
     * @return non-empty-string
     */
    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    /**
     * @return list<string>
     */
    public function getRoles(): array
    {
        return array_values(
            array_unique([
                ...$this->roles,
                'ROLE_USER',
            ])
        );
    }

    public function getPassword(): string
    {
        return $this->passwordHash;
    }

    public function eraseCredentials(): void {}

    public function isMfaEnabled(): bool
    {
        return $this->mfaEnabled;
    }

    public function totpSecretEncrypted(): ?string
    {
        return $this->totpSecretEncrypted;
    }

    public function mustChangePassword(): bool
    {
        return $this->mustChangePassword;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * @param list<string> $roles
     */
    public function replaceRoles(array $roles): void
    {
        $normalizedRoles = [];

        foreach ($roles as $role) {
            $role = strtoupper(trim($role));

            if ($role === '') {
                continue;
            }

            if (!str_starts_with($role, 'ROLE_')) {
                $role = 'ROLE_' . $role;
            }

            $normalizedRoles[] = $role;
        }

        $this->roles = array_values(
            array_unique($normalizedRoles)
        );
    }

    public function changePasswordHash(
        string $passwordHash,
        bool $requireChange = false
    ): void {
        $passwordHash = trim($passwordHash);

        if ($passwordHash === '') {
            throw new \InvalidArgumentException(
                'La contraseña cifrada no puede estar vacía.'
            );
        }

        $this->passwordHash = $passwordHash;
        $this->mustChangePassword = $requireChange;
    }

    public function confirmPasswordChange(): void
    {
        $this->mustChangePassword = false;
    }

    public function requirePasswordChange(): void
    {
        $this->mustChangePassword = true;
    }

    public function enableMfa(string $encryptedSecret): void
    {
        $encryptedSecret = trim($encryptedSecret);

        if ($encryptedSecret === '') {
            throw new \InvalidArgumentException(
                'El secreto TOTP cifrado no puede estar vacío.'
            );
        }

        $this->totpSecretEncrypted = $encryptedSecret;
        $this->mfaEnabled = true;
    }

    public function disableMfa(): void
    {
        $this->mfaEnabled = false;
        $this->totpSecretEncrypted = null;
    }
}
