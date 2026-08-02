<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'roles')]
#[ORM\UniqueConstraint(
    name: 'uq_role_scope_code',
    columns: ['tenant_id', 'code']
)]
final class Role
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\Column(
        name: 'tenant_id',
        type: 'uuid',
        nullable: true
    )]
    private ?Uuid $tenantId;

    /**
     * @var non-empty-string
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 80)]
    #[Assert\Regex(
        pattern: '/^[A-Z][A-Z0-9_:\.-]*$/',
        message: 'El código del rol contiene caracteres no válidos.'
    )]
    #[ORM\Column(length: 80)]
    private string $code;

    /**
     * @var non-empty-string
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    #[ORM\Column(length: 120)]
    private string $name;

    #[ORM\Column(
        name: 'is_system',
        options: ['default' => false],
        columnDefinition: 'TINYINT(1) NOT NULL DEFAULT 0'
    )]
    private bool $system;

    public function __construct(
        string $code,
        string $name,
        ?Uuid $tenantId = null,
        bool $system = false
    ) {
        if ($system && null !== $tenantId) {
            throw new \InvalidArgumentException(
                'Un rol global del sistema no puede pertenecer a un tenant.'
            );
        }

        $this->id = Uuid::v7();
        $this->tenantId = $tenantId;
        $this->code = self::normalizeCode($code);
        $this->name = self::normalizeName($name);
        $this->system = $system;
    }

    public static function system(
        string $code,
        string $name
    ): self {
        return new self(
            code: $code,
            name: $name,
            tenantId: null,
            system: true
        );
    }

    public static function tenant(
        Uuid $tenantId,
        string $code,
        string $name
    ): self {
        return new self(
            code: $code,
            name: $name,
            tenantId: $tenantId,
            system: false
        );
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function tenantId(): ?Uuid
    {
        return $this->tenantId;
    }

    /**
     * @return non-empty-string
     */
    public function code(): string
    {
        return $this->code;
    }

    /**
     * @return non-empty-string
     */
    public function name(): string
    {
        return $this->name;
    }

    public function isSystem(): bool
    {
        return $this->system;
    }

    public function isTenantRole(): bool
    {
        return null !== $this->tenantId;
    }

    public function rename(string $name): void
    {
        $this->name = self::normalizeName($name);
    }

    public function belongsToTenant(Uuid $tenantId): bool
    {
        return null !== $this->tenantId
            && $this->tenantId->equals($tenantId);
    }

    /**
     * @return non-empty-string
     */
    private static function normalizeCode(string $code): string
    {
        $code = strtoupper(trim($code));

        if ('' === $code) {
            throw new \InvalidArgumentException(
                'El código del rol no puede estar vacío.'
            );
        }

        if (mb_strlen($code) > 80) {
            throw new \InvalidArgumentException(
                'El código del rol no puede superar 80 caracteres.'
            );
        }

        if (1 !== preg_match('/^[A-Z][A-Z0-9_:\.-]*$/', $code)) {
            throw new \InvalidArgumentException(
                'El código del rol contiene caracteres no válidos.'
            );
        }

        return $code;
    }

    /**
     * @return non-empty-string
     */
    private static function normalizeName(string $name): string
    {
        $name = trim($name);

        if ('' === $name) {
            throw new \InvalidArgumentException(
                'El nombre del rol no puede estar vacío.'
            );
        }

        if (mb_strlen($name) > 120) {
            throw new \InvalidArgumentException(
                'El nombre del rol no puede superar 120 caracteres.'
            );
        }

        return $name;
    }
}
