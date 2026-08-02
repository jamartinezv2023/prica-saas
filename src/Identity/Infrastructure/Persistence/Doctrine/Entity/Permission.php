<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Persistence\Doctrine\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'permissions')]
#[ORM\UniqueConstraint(
    name: 'uq_permission_code',
    columns: ['code']
)]
final class Permission
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    /**
     * @var non-empty-string
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    #[Assert\Regex(
        pattern: '/^[A-Z][A-Z0-9_:\.-]*$/',
        message: 'El código del permiso debe usar letras mayúsculas, números y separadores válidos.'
    )]
    #[ORM\Column(length: 100)]
    private string $code;

    /**
     * @var non-empty-string
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 150)]
    #[ORM\Column(length: 150)]
    private string $name;

    /**
     * @var non-empty-string
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 80)]
    #[ORM\Column(length: 80)]
    private string $module;

    public function __construct(
        string $code,
        string $name,
        string $module
    ) {
        $this->id = Uuid::v7();
        $this->code = self::normalizeCode($code);
        $this->name = self::requireNonEmpty(
            $name,
            'El nombre del permiso no puede estar vacío.'
        );
        $this->module = self::normalizeModule($module);
    }

    public function id(): Uuid
    {
        return $this->id;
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

    /**
     * @return non-empty-string
     */
    public function module(): string
    {
        return $this->module;
    }

    public function rename(string $name): void
    {
        $this->name = self::requireNonEmpty(
            $name,
            'El nombre del permiso no puede estar vacío.'
        );
    }

    public function changeModule(string $module): void
    {
        $this->module = self::normalizeModule($module);
    }

    /**
     * @return non-empty-string
     */
    private static function normalizeCode(string $code): string
    {
        $code = strtoupper(trim($code));

        if ('' === $code) {
            throw new \InvalidArgumentException(
                'El código del permiso no puede estar vacío.'
            );
        }

        if (1 !== preg_match('/^[A-Z][A-Z0-9_:\.-]*$/', $code)) {
            throw new \InvalidArgumentException(
                'El código del permiso contiene caracteres no válidos.'
            );
        }

        if (mb_strlen($code) > 100) {
            throw new \InvalidArgumentException(
                'El código del permiso no puede superar 100 caracteres.'
            );
        }

        return $code;
    }

    /**
     * @return non-empty-string
     */
    private static function normalizeModule(string $module): string
    {
        $module = strtoupper(trim($module));

        if ('' === $module) {
            throw new \InvalidArgumentException(
                'El módulo del permiso no puede estar vacío.'
            );
        }

        if (mb_strlen($module) > 80) {
            throw new \InvalidArgumentException(
                'El módulo no puede superar 80 caracteres.'
            );
        }

        return $module;
    }

    /**
     * @return non-empty-string
     */
    private static function requireNonEmpty(
        string $value,
        string $message
    ): string {
        $value = trim($value);

        if ('' === $value) {
            throw new \InvalidArgumentException($message);
        }

        return $value;
    }
}
