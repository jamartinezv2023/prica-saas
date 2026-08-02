<?php

declare(strict_types=1);

namespace App\Tenant\Infrastructure\Persistence\Doctrine\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'tenant_branding')]
final class TenantBranding
{
    public const DEFAULT_PRIMARY_COLOR = '#15803D';
    public const DEFAULT_SECONDARY_COLOR = '#0F172A';
    public const DEFAULT_ACCENT_COLOR = '#2563EB';

    #[ORM\Id]
    #[ORM\OneToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(
        name: 'tenant_id',
        referencedColumnName: 'id',
        nullable: false,
        onDelete: 'CASCADE'
    )]
    private Tenant $tenant;

    #[Assert\Length(max: 255)]
    #[ORM\Column(
        name: 'logo_path',
        length: 255,
        nullable: true
    )]
    private ?string $logoPath = null;

    #[Assert\Length(max: 255)]
    #[ORM\Column(
        name: 'favicon_path',
        length: 255,
        nullable: true
    )]
    private ?string $faviconPath = null;

    #[Assert\Regex(
        pattern: '/^#[0-9A-Fa-f]{6}$/',
        message: 'El color primario debe usar formato hexadecimal #RRGGBB.'
    )]
    #[ORM\Column(
        name: 'primary_color',
        length: 7,
        options: ['fixed' => true, 'default' => self::DEFAULT_PRIMARY_COLOR],
        columnDefinition: "CHAR(7) NOT NULL DEFAULT '#15803D'"
    )]
    private string $primaryColor = self::DEFAULT_PRIMARY_COLOR;

    #[Assert\Regex(
        pattern: '/^#[0-9A-Fa-f]{6}$/',
        message: 'El color secundario debe usar formato hexadecimal #RRGGBB.'
    )]
    #[ORM\Column(
        name: 'secondary_color',
        length: 7,
        options: ['fixed' => true, 'default' => self::DEFAULT_SECONDARY_COLOR],
        columnDefinition: "CHAR(7) NOT NULL DEFAULT '#0F172A'"
    )]
    private string $secondaryColor = self::DEFAULT_SECONDARY_COLOR;

    #[Assert\Regex(
        pattern: '/^#[0-9A-Fa-f]{6}$/',
        message: 'El color de acento debe usar formato hexadecimal #RRGGBB.'
    )]
    #[ORM\Column(
        name: 'accent_color',
        length: 7,
        options: ['fixed' => true, 'default' => self::DEFAULT_ACCENT_COLOR],
        columnDefinition: "CHAR(7) NOT NULL DEFAULT '#2563EB'"
    )]
    private string $accentColor = self::DEFAULT_ACCENT_COLOR;

    #[Assert\Length(max: 100)]
    #[ORM\Column(
        name: 'institution_short_name',
        length: 100,
        nullable: true
    )]
    private ?string $institutionShortName = null;

    #[Assert\Length(max: 120)]
    #[ORM\Column(
        name: 'email_from_name',
        length: 120,
        nullable: true
    )]
    private ?string $emailFromName = null;

    #[ORM\Column(
        name: 'updated_at',
        type: 'datetime_immutable',
        nullable: true,
        columnDefinition: 'DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP'
    )]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct(Tenant $tenant)
    {
        $this->tenant = $tenant;
    }

    public function tenant(): Tenant
    {
        return $this->tenant;
    }

    public function logoPath(): ?string
    {
        return $this->logoPath;
    }

    public function faviconPath(): ?string
    {
        return $this->faviconPath;
    }

    public function primaryColor(): string
    {
        return $this->primaryColor;
    }

    public function secondaryColor(): string
    {
        return $this->secondaryColor;
    }

    public function accentColor(): string
    {
        return $this->accentColor;
    }

    public function institutionShortName(): ?string
    {
        return $this->institutionShortName;
    }

    public function emailFromName(): ?string
    {
        return $this->emailFromName;
    }

    public function updatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function changeLogoPath(?string $logoPath): void
    {
        $this->logoPath = $this->normalizeNullable($logoPath);
        $this->touch();
    }

    public function changeFaviconPath(?string $faviconPath): void
    {
        $this->faviconPath = $this->normalizeNullable($faviconPath);
        $this->touch();
    }

    public function changeColors(
        string $primaryColor,
        string $secondaryColor,
        string $accentColor
    ): void {
        $this->assertHexColor($primaryColor);
        $this->assertHexColor($secondaryColor);
        $this->assertHexColor($accentColor);

        $this->primaryColor = strtoupper($primaryColor);
        $this->secondaryColor = strtoupper($secondaryColor);
        $this->accentColor = strtoupper($accentColor);
        $this->touch();
    }

    public function changeInstitutionShortName(
        ?string $institutionShortName
    ): void {
        $this->institutionShortName = $this->normalizeNullable(
            $institutionShortName
        );

        $this->touch();
    }

    public function changeEmailFromName(?string $emailFromName): void
    {
        $this->emailFromName = $this->normalizeNullable(
            $emailFromName
        );

        $this->touch();
    }

    public function restoreDefaultColors(): void
    {
        $this->primaryColor = self::DEFAULT_PRIMARY_COLOR;
        $this->secondaryColor = self::DEFAULT_SECONDARY_COLOR;
        $this->accentColor = self::DEFAULT_ACCENT_COLOR;
        $this->touch();
    }

    private function assertHexColor(string $color): void
    {
        if (1 !== preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
            throw new \InvalidArgumentException(
                'El color debe usar formato hexadecimal #RRGGBB.'
            );
        }
    }

    private function normalizeNullable(?string $value): ?string
    {
        if (null === $value) {
            return null;
        }

        $value = trim($value);

        return '' === $value ? null : $value;
    }

    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
