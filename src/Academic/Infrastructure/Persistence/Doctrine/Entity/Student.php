<?php

declare(strict_types=1);

namespace App\Academic\Infrastructure\Persistence\Doctrine\Entity;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'students')]
#[ORM\UniqueConstraint(
    name: 'uq_student_tenant_institutional_code',
    columns: ['tenant_id', 'institutional_code']
)]
#[ORM\UniqueConstraint(
    name: 'uq_student_tenant_document',
    columns: ['tenant_id', 'document_number']
)]
#[ORM\Index(
    name: 'idx_student_tenant_active_name',
    columns: ['tenant_id', 'active', 'last_names', 'first_names']
)]
final class Student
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

    #[ORM\Column(name: 'institutional_code', length: 60)]
    private string $institutionalCode;

    #[ORM\Column(name: 'document_type', length: 30, nullable: true)]
    private ?string $documentType = null;

    #[ORM\Column(name: 'document_number', length: 60, nullable: true)]
    private ?string $documentNumber = null;

    #[ORM\Column(name: 'first_names', length: 120)]
    private string $firstNames;

    #[ORM\Column(name: 'last_names', length: 120)]
    private string $lastNames;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $email = null;

    #[ORM\Column(
        options: ['default' => true],
        columnDefinition: 'TINYINT(1) NOT NULL DEFAULT 1'
    )]
    private bool $active = true;

    public function __construct(
        Tenant $tenant,
        string $institutionalCode,
        string $firstNames,
        string $lastNames,
        ?string $documentType = null,
        ?string $documentNumber = null,
        ?string $email = null
    ) {
        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->institutionalCode = self::required(
            $institutionalCode,
            60,
            'El código institucional del estudiante'
        );
        $this->updateProfile(
            $firstNames,
            $lastNames,
            $documentType,
            $documentNumber,
            $email
        );
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function tenant(): Tenant
    {
        return $this->tenant;
    }

    public function institutionalCode(): string
    {
        return $this->institutionalCode;
    }

    public function firstNames(): string
    {
        return $this->firstNames;
    }

    public function lastNames(): string
    {
        return $this->lastNames;
    }

    public function fullName(): string
    {
        return trim($this->lastNames . ', ' . $this->firstNames);
    }

    public function documentType(): ?string
    {
        return $this->documentType;
    }

    public function documentNumber(): ?string
    {
        return $this->documentNumber;
    }

    public function email(): ?string
    {
        return $this->email;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function updateProfile(
        string $firstNames,
        string $lastNames,
        ?string $documentType,
        ?string $documentNumber,
        ?string $email
    ): void {
        $this->firstNames = self::required(
            $firstNames,
            120,
            'Los nombres'
        );
        $this->lastNames = self::required(
            $lastNames,
            120,
            'Los apellidos'
        );
        $this->documentType = self::optional($documentType, 30);
        $this->documentNumber = self::optional($documentNumber, 60);
        $this->email = self::normalizeEmail($email);
    }

    public function activate(): void
    {
        $this->active = true;
    }

    public function deactivate(): void
    {
        $this->active = false;
    }

    private static function required(
        string $value,
        int $maxLength,
        string $label
    ): string {
        $value = trim($value);

        if ('' === $value) {
            throw new \InvalidArgumentException(
                $label . ' no puede estar vacío.'
            );
        }

        if (mb_strlen($value) > $maxLength) {
            throw new \InvalidArgumentException(
                $label . ' supera la longitud permitida.'
            );
        }

        return $value;
    }

    private static function optional(
        ?string $value,
        int $maxLength
    ): ?string {
        $value = null === $value ? '' : trim($value);

        if ('' === $value) {
            return null;
        }

        if (mb_strlen($value) > $maxLength) {
            throw new \InvalidArgumentException(
                'Un dato opcional supera la longitud permitida.'
            );
        }

        return $value;
    }

    private static function normalizeEmail(?string $email): ?string
    {
        $email = null === $email ? '' : mb_strtolower(trim($email));

        if ('' === $email) {
            return null;
        }

        if (
            mb_strlen($email) > 180
            || false === filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {
            throw new \InvalidArgumentException(
                'El correo electrónico del estudiante no es válido.'
            );
        }

        return $email;
    }
}
