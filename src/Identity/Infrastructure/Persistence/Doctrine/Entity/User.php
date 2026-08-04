<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine\Entity;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'users')]
#[ORM\UniqueConstraint(
    name: 'uq_user_tenant_email',
    columns: ['tenant_id', 'email']
)]
#[ORM\Index(
    name: 'idx_user_tenant_status',
    columns: ['tenant_id', 'status']
)]
#[ORM\Index(
    name: 'fk_user_person',
    columns: ['person_id']
)]
final class User implements
    UserInterface,
    PasswordAuthenticatedUserInterface
{
    public const STATUS_PENDING = 'PENDING';
    public const STATUS_ACTIVE = 'ACTIVE';
    public const STATUS_INACTIVE = 'INACTIVE';
    public const STATUS_LOCKED = 'LOCKED';

    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(
        name: 'tenant_id',
        referencedColumnName: 'id',
        nullable: false
    )]
    private Tenant $tenant;

    #[ORM\ManyToOne(targetEntity: Person::class)]
    #[ORM\JoinColumn(
        name: 'person_id',
        referencedColumnName: 'id',
        nullable: true
    )]
    private ?Person $person = null;

    /**
     * @var non-empty-string
     */
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 190)]
    #[ORM\Column(length: 190)]
    private string $email;

    /**
     * @var non-empty-string
     */
    #[ORM\Column(name: 'password_hash', length: 255)]
    private string $passwordHash;

    #[ORM\Column(
        length: 20,
        columnDefinition: "ENUM('PENDING','ACTIVE','INACTIVE','LOCKED') " .
            "NOT NULL DEFAULT 'PENDING'"
    )]
    private string $status = self::STATUS_PENDING;

    #[ORM\Column(
        name: 'must_change_password',
        options: ['default' => true],
        columnDefinition: 'TINYINT(1) NOT NULL DEFAULT 1'
    )]
    private bool $mustChangePassword = true;

    #[ORM\Column(
        name: 'failed_attempts',
        type: 'smallint',
        options: [
            'unsigned' => true,
            'default' => 0,
        ]
    )]
    private int $failedAttempts = 0;

    #[ORM\Column(
        name: 'locked_until',
        type: 'datetime_immutable',
        nullable: true
    )]
    private ?\DateTimeImmutable $lockedUntil = null;

    #[ORM\Column(
        name: 'last_login_at',
        type: 'datetime_immutable',
        nullable: true
    )]
    private ?\DateTimeImmutable $lastLoginAt = null;

    #[ORM\Column(
        name: 'mfa_enabled',
        options: ['default' => false],
        columnDefinition: 'TINYINT(1) NOT NULL DEFAULT 0'
    )]
    private bool $mfaEnabled = false;

    #[ORM\Column(
        name: 'totp_secret_encrypted',
        length: 500,
        nullable: true
    )]
    private ?string $totpSecretEncrypted = null;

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

    /**
     * @var Collection<int, UserRole>
     */
    #[ORM\OneToMany(
        mappedBy: 'user',
        targetEntity: UserRole::class,
        cascade: ['persist', 'remove'],
        orphanRemoval: true
    )]
    private Collection $roleAssignments;

    public function __construct(
        Tenant $tenant,
        string $email,
        string $passwordHash,
        ?Person $person = null
    ) {
        if (
            null !== $person
            && !$person->tenant()->id()->equals($tenant->id())
        ) {
            throw new \InvalidArgumentException(
                'La persona y el usuario deben pertenecer al mismo tenant.'
            );
        }

        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->person = $person;
        $this->email = self::normalizeEmail($email);
        $this->passwordHash = self::requirePasswordHash(
            $passwordHash
        );
        $this->createdAt = new \DateTimeImmutable();
        $this->roleAssignments = new ArrayCollection();
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function tenant(): Tenant
    {
        return $this->tenant;
    }

    public function tenantId(): Uuid
    {
        return $this->tenant->id();
    }

    public function person(): ?Person
    {
        return $this->person;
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
        $roles = ['ROLE_USER'];

        foreach ($this->roleAssignments as $assignment) {
            $code = $assignment->role()->code();

            $roles[] = str_starts_with($code, 'ROLE_')
                ? $code
                : 'ROLE_' . $code;
        }

        return array_values(array_unique($roles));
    }

    /**
     * @return non-empty-string
     */
    public function getPassword(): string
    {
        return $this->passwordHash;
    }

    public function eraseCredentials(): void {}

    public function status(): string
    {
        return $this->status;
    }

    public function mustChangePassword(): bool
    {
        return $this->mustChangePassword;
    }

    public function failedAttempts(): int
    {
        return $this->failedAttempts;
    }

    public function lockedUntil(): ?\DateTimeImmutable
    {
        return $this->lockedUntil;
    }

    public function lastLoginAt(): ?\DateTimeImmutable
    {
        return $this->lastLoginAt;
    }

    public function isMfaEnabled(): bool
    {
        return $this->mfaEnabled;
    }

    public function totpSecretEncrypted(): ?string
    {
        return $this->totpSecretEncrypted;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * @return Collection<int, UserRole>
     */
    public function roleAssignments(): Collection
    {
        return $this->roleAssignments;
    }

    public function associatePerson(?Person $person): void
    {
        if (
            null !== $person
            && !$person->tenant()->id()->equals(
                $this->tenant->id()
            )
        ) {
            throw new \InvalidArgumentException(
                'La persona y el usuario deben pertenecer al mismo tenant.'
            );
        }

        $this->person = $person;
        $this->touch();
    }

    public function changeEmail(string $email): void
    {
        $this->email = self::normalizeEmail($email);
        $this->touch();
    }

    public function changePasswordHash(
        string $passwordHash,
        bool $requireChange = false
    ): void {
        $this->passwordHash = self::requirePasswordHash(
            $passwordHash
        );
        $this->mustChangePassword = $requireChange;
        $this->touch();
    }

    public function confirmPasswordChange(): void
    {
        $this->mustChangePassword = false;
        $this->touch();
    }

    public function activate(): void
    {
        $this->status = self::STATUS_ACTIVE;
        $this->failedAttempts = 0;
        $this->lockedUntil = null;
        $this->touch();
    }

    public function deactivate(): void
    {
        $this->status = self::STATUS_INACTIVE;
        $this->touch();
    }

    public function registerFailedAttempt(
        int $maximumAttempts = 5,
        int $lockMinutes = 15
    ): void {
        if ($maximumAttempts < 1 || $lockMinutes < 1) {
            throw new \InvalidArgumentException(
                'La política de bloqueo no es válida.'
            );
        }

        ++$this->failedAttempts;

        if ($this->failedAttempts >= $maximumAttempts) {
            $this->status = self::STATUS_LOCKED;
            $this->lockedUntil = new \DateTimeImmutable(
                sprintf('+%d minutes', $lockMinutes)
            );
        }

        $this->touch();
    }

    public function registerSuccessfulLogin(): void
    {
        $this->failedAttempts = 0;
        $this->lockedUntil = null;
        $this->lastLoginAt = new \DateTimeImmutable();

        if (self::STATUS_LOCKED === $this->status) {
            $this->status = self::STATUS_ACTIVE;
        }

        $this->touch();
    }

    public function isLocked(): bool
    {
        if (self::STATUS_LOCKED !== $this->status) {
            return false;
        }

        if (null === $this->lockedUntil) {
            return true;
        }

        return $this->lockedUntil > new \DateTimeImmutable();
    }

    public function enableMfa(string $encryptedSecret): void
    {
        $encryptedSecret = trim($encryptedSecret);

        if ('' === $encryptedSecret) {
            throw new \InvalidArgumentException(
                'El secreto TOTP cifrado no puede estar vacío.'
            );
        }

        if (mb_strlen($encryptedSecret) > 500) {
            throw new \InvalidArgumentException(
                'El secreto TOTP cifrado supera la longitud permitida.'
            );
        }

        $this->totpSecretEncrypted = $encryptedSecret;
        $this->mfaEnabled = true;
        $this->touch();
    }

    public function disableMfa(): void
    {
        $this->mfaEnabled = false;
        $this->totpSecretEncrypted = null;
        $this->touch();
    }

    public function addRoleAssignment(
        UserRole $assignment
    ): void {
        if ($assignment->user() !== $this) {
            throw new \InvalidArgumentException(
                'La asignación pertenece a otro usuario.'
            );
        }

        foreach ($this->roleAssignments as $existing) {
            if (
                $existing->role()->id()->equals(
                    $assignment->role()->id()
                )
            ) {
                return;
            }
        }

        $this->roleAssignments->add($assignment);
    }

    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    /**
     * @return non-empty-string
     */
    private static function normalizeEmail(string $email): string
    {
        $email = mb_strtolower(trim($email));

        if (
            '' === $email
            || false === filter_var(
                $email,
                FILTER_VALIDATE_EMAIL
            )
        ) {
            throw new \InvalidArgumentException(
                'El correo electrónico no tiene un formato válido.'
            );
        }

        if (mb_strlen($email) > 190) {
            throw new \InvalidArgumentException(
                'El correo no puede superar 190 caracteres.'
            );
        }

        return $email;
    }

    /**
     * @return non-empty-string
     */
    private static function requirePasswordHash(
        string $passwordHash
    ): string {
        $passwordHash = trim($passwordHash);

        if ('' === $passwordHash) {
            throw new \InvalidArgumentException(
                'La contraseña cifrada no puede estar vacía.'
            );
        }

        return $passwordHash;
    }
}
