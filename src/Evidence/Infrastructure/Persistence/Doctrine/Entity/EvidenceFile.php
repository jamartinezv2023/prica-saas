<?php

declare(strict_types=1);

namespace App\Evidence\Infrastructure\Persistence\Doctrine\Entity;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'evidence_files')]
#[ORM\UniqueConstraint(
    name: 'uq_evidence_file_checksum',
    columns: ['evidence_id', 'checksum_sha256']
)]
#[ORM\Index(
    name: 'idx_file_tenant_category',
    columns: ['tenant_id', 'category']
)]
final class EvidenceFile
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

    #[ORM\ManyToOne(targetEntity: Evidence::class)]
    #[ORM\JoinColumn(
        name: 'evidence_id',
        referencedColumnName: 'id',
        nullable: false,
        onDelete: 'CASCADE'
    )]
    private Evidence $evidence;

    /**
     * @var non-empty-string
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 40)]
    #[ORM\Column(length: 40)]
    private string $category;

    /**
     * @var non-empty-string
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 500)]
    #[ORM\Column(name: 'storage_key', length: 500)]
    private string $storageKey;

    /**
     * @var non-empty-string
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    #[ORM\Column(name: 'original_name', length: 255)]
    private string $originalName;

    /**
     * @var non-empty-string
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 15)]
    #[ORM\Column(length: 15)]
    private string $extension;

    /**
     * @var non-empty-string
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 150)]
    #[ORM\Column(name: 'mime_type', length: 150)]
    private string $mimeType;

    /**
     * Se conserva como string porque Doctrine representa BIGINT
     * de forma segura sin depender del tamaño entero de PHP.
     *
     * @var numeric-string
     */
    #[ORM\Column(
        name: 'size_bytes',
        type: 'bigint',
        options: ['unsigned' => true],
        columnDefinition: 'BIGINT UNSIGNED NOT NULL'
    )]
    private string $sizeBytes;

    /**
     * @var non-empty-string
     */
    #[Assert\Regex(
        pattern: '/^[a-f0-9]{64}$/',
        message: 'El checksum debe ser SHA-256 hexadecimal.'
    )]
    #[ORM\Column(
        name: 'checksum_sha256',
        length: 64,
        options: ['fixed' => true],
        columnDefinition: 'CHAR(64) NOT NULL'
    )]
    private string $checksumSha256;

    #[ORM\Column(
        name: 'created_at',
        type: 'datetime_immutable',
        columnDefinition: 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP'
    )]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        Tenant $tenant,
        Evidence $evidence,
        string $category,
        string $storageKey,
        string $originalName,
        string $extension,
        string $mimeType,
        int|string $sizeBytes,
        string $checksumSha256
    ) {
        if (!$evidence->tenantId()->equals($tenant->id())) {
            throw new \InvalidArgumentException(
                'La evidencia y el archivo deben pertenecer al mismo tenant.'
            );
        }

        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->evidence = $evidence;
        $this->category = self::requireText(
            $category,
            40,
            'La categoría'
        );
        $this->storageKey = self::requireText(
            $storageKey,
            500,
            'La clave de almacenamiento'
        );
        $this->originalName = self::requireText(
            $originalName,
            255,
            'El nombre original'
        );
        $this->extension = self::normalizeExtension(
            $extension
        );
        $this->mimeType = self::normalizeMimeType(
            $mimeType
        );
        $this->sizeBytes = self::normalizeSize(
            $sizeBytes
        );
        $this->checksumSha256 = self::normalizeChecksum(
            $checksumSha256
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

    public function evidence(): Evidence
    {
        return $this->evidence;
    }

    /**
     * @return non-empty-string
     */
    public function category(): string
    {
        return $this->category;
    }

    /**
     * @return non-empty-string
     */
    public function storageKey(): string
    {
        return $this->storageKey;
    }

    /**
     * @return non-empty-string
     */
    public function originalName(): string
    {
        return $this->originalName;
    }

    /**
     * @return non-empty-string
     */
    public function extension(): string
    {
        return $this->extension;
    }

    /**
     * @return non-empty-string
     */
    public function mimeType(): string
    {
        return $this->mimeType;
    }

    /**
     * @return numeric-string
     */
    public function sizeBytes(): string
    {
        return $this->sizeBytes;
    }

    /**
     * @return non-empty-string
     */
    public function checksumSha256(): string
    {
        return $this->checksumSha256;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function changeCategory(string $category): void
    {
        $this->category = self::requireText(
            $category,
            40,
            'La categoría'
        );
    }

    public function renameOriginalFile(
        string $originalName
    ): void {
        $this->originalName = self::requireText(
            $originalName,
            255,
            'El nombre original'
        );
    }

    /**
     * @return non-empty-string
     */
    private static function requireText(
        string $value,
        int $maximumLength,
        string $field
    ): string {
        $value = trim($value);

        if ('' === $value) {
            throw new \InvalidArgumentException(
                sprintf('%s no puede estar vacío.', $field)
            );
        }

        if (mb_strlen($value) > $maximumLength) {
            throw new \InvalidArgumentException(
                sprintf(
                    '%s no puede superar %d caracteres.',
                    $field,
                    $maximumLength
                )
            );
        }

        return $value;
    }

    /**
     * @return non-empty-string
     */
    private static function normalizeExtension(
        string $extension
    ): string {
        $extension = mb_strtolower(
            ltrim(trim($extension), '.')
        );

        if ('' === $extension) {
            throw new \InvalidArgumentException(
                'La extensión no puede estar vacía.'
            );
        }

        if (mb_strlen($extension) > 15) {
            throw new \InvalidArgumentException(
                'La extensión no puede superar 15 caracteres.'
            );
        }

        return $extension;
    }

    /**
     * @return non-empty-string
     */
    private static function normalizeMimeType(
        string $mimeType
    ): string {
        $mimeType = mb_strtolower(trim($mimeType));

        if (
            '' === $mimeType
            || !str_contains($mimeType, '/')
        ) {
            throw new \InvalidArgumentException(
                'El tipo MIME no tiene un formato válido.'
            );
        }

        if (mb_strlen($mimeType) > 150) {
            throw new \InvalidArgumentException(
                'El tipo MIME no puede superar 150 caracteres.'
            );
        }

        return $mimeType;
    }

    /**
     * @return numeric-string
     */
    private static function normalizeSize(
        int|string $sizeBytes
    ): string {
        $size = (string) $sizeBytes;

        if (
            !is_numeric($size)
            || 1 !== preg_match(
                '/^[0-9]*[1-9][0-9]*$/',
                $size
            )
        ) {
            throw new \InvalidArgumentException(
                'El tamaño del archivo debe ser un entero positivo.'
            );
        }

        return $size;
    }

    /**
     * @return non-empty-string
     */
    private static function normalizeChecksum(
        string $checksum
    ): string {
        $checksum = mb_strtolower(trim($checksum));

        if (
            1 !== preg_match(
                '/^[a-f0-9]{64}$/',
                $checksum
            )
        ) {
            throw new \InvalidArgumentException(
                'El checksum debe ser SHA-256 hexadecimal.'
            );
        }

        return $checksum;
    }
}
