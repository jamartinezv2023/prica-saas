<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine\Entity;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'persons')]
#[ORM\UniqueConstraint(
    name: 'uq_person_tenant_document',
    columns: [
        'tenant_id',
        'document_type',
        'document_number',
    ]
)]
#[ORM\Index(
    name: 'idx_person_tenant_name',
    columns: [
        'tenant_id',
        'last_names',
        'first_names',
    ]
)]
final class Person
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

    #[Assert\Length(max: 20)]
    #[ORM\Column(
        name: 'document_type',
        length: 20,
        nullable: true
    )]
    private ?string $documentType = null;

    #[Assert\Length(max: 40)]
    #[ORM\Column(
        name: 'document_number',
        length: 40,
        nullable: true
    )]
    private ?string $documentNumber = null;

    /**
     * @var non-empty-string
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    #[ORM\Column(name: 'first_names', length: 120)]
    private string $firstNames;

    /**
     * @var non-empty-string
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    #[ORM\Column(name: 'last_names', length: 120)]
    private string $lastNames;

    #[Assert\Email]
    #[Assert\Length(max: 190)]
    #[ORM\Column(
        name: 'personal_email',
        length: 190,
        nullable: true
    )]
    private ?string $personalEmail = null;

    #[Assert\Length(max: 30)]
    #[ORM\Column(length: 30, nullable: true)]
    private ?string $phone = null;

    #[ORM\Column(
        name: 'created_at',
        type: 'datetime_immutable',
        columnDefinition: 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP'
    )]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        Tenant $tenant,
        string $firstNames,
        string $lastNames
    ) {
        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->firstNames = self::requireName(
            $firstNames,
            'Los nombres no pueden estar vacíos.'
        );
        $this->lastNames = self::requireName(
            $lastNames,
            'Los apellidos no pueden estar vacíos.'
        );
        $this->createdAt = new \DateTimeImmutable();
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function tenant(): Tenant
    {
        return $this->tenant;
    }

    public function documentType(): ?string
    {
        return $this->documentType;
    }

    public function documentNumber(): ?string
    {
        return $this->documentNumber;
    }

    /**
     * @return non-empty-string
     */
    public function firstNames(): string
    {
        return $this->firstNames;
    }

    /**
     * @return non-empty-string
     */
    public function lastNames(): string
    {
        return $this->lastNames;
    }

    /**
     * @return non-empty-string
     */
    public function fullName(): string
    {
        return $this->firstNames . ' ' . $this->lastNames;
    }

    public function personalEmail(): ?string
    {
        return $this->personalEmail;
    }

    public function phone(): ?string
    {
        return $this->phone;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function rename(
        string $firstNames,
        string $lastNames
    ): void {
        $this->firstNames = self::requireName(
            $firstNames,
            'Los nombres no pueden estar vacíos.'
        );
        $this->lastNames = self::requireName(
            $lastNames,
            'Los apellidos no pueden estar vacíos.'
        );
    }

    public function changeDocument(
        ?string $documentType,
        ?string $documentNumber
    ): void {
        $documentType = self::normalizeNullable($documentType);
        $documentNumber = self::normalizeNullable($documentNumber);

        if (
            (null === $documentType) !==
            (null === $documentNumber)
        ) {
            throw new \InvalidArgumentException(
                'El tipo y el número de documento deben registrarse juntos.'
            );
        }

        $this->documentType = null === $documentType
            ? null
            : strtoupper($documentType);

        $this->documentNumber = $documentNumber;
    }

    public function changeContact(
        ?string $personalEmail,
        ?string $phone
    ): void {
        $personalEmail = self::normalizeNullable($personalEmail);

        if (
            null !== $personalEmail
            && false === filter_var(
                $personalEmail,
                FILTER_VALIDATE_EMAIL
            )
        ) {
            throw new \InvalidArgumentException(
                'El correo personal no tiene un formato válido.'
            );
        }

        $this->personalEmail = null === $personalEmail
            ? null
            : mb_strtolower($personalEmail);

        $this->phone = self::normalizeNullable($phone);
    }

    /**
     * @return non-empty-string
     */
    private static function requireName(
        string $value,
        string $message
    ): string {
        $value = trim($value);

        if ('' === $value) {
            throw new \InvalidArgumentException($message);
        }

        if (mb_strlen($value) > 120) {
            throw new \InvalidArgumentException(
                'El nombre no puede superar 120 caracteres.'
            );
        }

        return $value;
    }

    private static function normalizeNullable(
        ?string $value
    ): ?string {
        if (null === $value) {
            return null;
        }

        $value = trim($value);

        return '' === $value ? null : $value;
    }
}
