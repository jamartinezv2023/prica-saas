<?php

declare(strict_types=1);

namespace App\Tests\Support\Database;

final readonly class TestRunId
{
    private const MAX_DATABASE_LENGTH = 64;

    /**
     * @var non-empty-string
     */
    private string $value;

    /**
     * @param non-empty-string $value
     */
    private function __construct(
        string $value
    ) {
        $this->value = $value;
    }

    public static function generate(
        string $prefix = 'prica_test'
    ): self {
        $normalizedPrefix = self::normalizePrefix(
            $prefix
        );

        $timestamp = gmdate('Ymd_His');

        $random = bin2hex(
            random_bytes(6)
        );

        $value = mb_substr(
            sprintf(
                '%s_%s_%s',
                $normalizedPrefix,
                $timestamp,
                $random
            ),
            0,
            self::MAX_DATABASE_LENGTH
        );

        if ('' === $value) {
            throw new \RuntimeException(
                'No fue posible generar el identificador de la prueba.'
            );
        }

        /** @var non-empty-string $value */
        return new self(
            $value
        );
    }

    /**
     * @return non-empty-string
     */
    public function value(): string
    {
        return $this->value;
    }

    /**
     * @return non-empty-string
     */
    private static function normalizePrefix(
        string $prefix
    ): string {
        $prefix = mb_strtolower(
            trim($prefix)
        );

        $normalizedPrefix = preg_replace(
            '/[^a-z0-9_]+/',
            '_',
            $prefix
        );

        if (!is_string($normalizedPrefix)) {
            throw new \RuntimeException(
                'No fue posible normalizar el prefijo.'
            );
        }

        $normalizedPrefix = trim(
            $normalizedPrefix,
            '_'
        );

        if ('' === $normalizedPrefix) {
            throw new \InvalidArgumentException(
                'El prefijo de la ejecución no puede estar vacío.'
            );
        }

        /** @var non-empty-string $normalizedPrefix */
        return $normalizedPrefix;
    }
}
