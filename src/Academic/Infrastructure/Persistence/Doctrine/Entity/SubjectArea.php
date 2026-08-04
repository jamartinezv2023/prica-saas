<?php

declare(strict_types=1);

namespace App\Academic\Infrastructure\Persistence\Doctrine\Entity;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'subject_areas')]
#[ORM\UniqueConstraint(
    name: 'uq_area_tenant_code',
    columns: ['tenant_id', 'code']
)]
#[ORM\UniqueConstraint(
    name: 'uq_area_tenant_name',
    columns: ['tenant_id', 'name']
)]
final class SubjectArea
{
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

    /**
     * @var non-empty-string
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 30)]
    #[ORM\Column(length: 30)]
    private string $code;

    /**
     * @var non-empty-string
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    #[ORM\Column(length: 120)]
    private string $name;

    #[ORM\Column(
        options: ['default' => true],
        columnDefinition: 'TINYINT(1) NOT NULL DEFAULT 1'
    )]
    private bool $active = true;

    public function __construct(
        Tenant $tenant,
        string $code,
        string $name
    ) {
        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->code = self::normalizeCode($code);
        $this->name = self::normalizeName($name);
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function tenant(): Tenant
    {
        return $this->tenant;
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

    public function isActive(): bool
    {
        return $this->active;
    }

    public function changeCode(string $code): void
    {
        $this->code = self::normalizeCode($code);
    }

    public function rename(string $name): void
    {
        $this->name = self::normalizeName($name);
    }

    public function activate(): void
    {
        $this->active = true;
    }

    public function deactivate(): void
    {
        $this->active = false;
    }

    /**
     * @return non-empty-string
     */
    private static function normalizeCode(string $code): string
    {
        $code = strtoupper(trim($code));

        if ('' === $code) {
            throw new \InvalidArgumentException(
                'El código del área no puede estar vacío.'
            );
        }

        if (mb_strlen($code) > 30) {
            throw new \InvalidArgumentException(
                'El código del área no puede superar 30 caracteres.'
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
                'El nombre del área no puede estar vacío.'
            );
        }

        if (mb_strlen($name) > 120) {
            throw new \InvalidArgumentException(
                'El nombre del área no puede superar 120 caracteres.'
            );
        }

        return $name;
    }
}
