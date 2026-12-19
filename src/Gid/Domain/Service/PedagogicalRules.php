<?php

declare(strict_types=1);

namespace App\Gid\Domain\Service;

final class PedagogicalRules
{
    public static function text(string $value): string
    {
        $value = trim($value);
        if ($value === '' || strlen($value) > 12000 || !preg_match('//u', $value)) {
            throw new \InvalidArgumentException('Contenido inválido');
        } return $value;
    }
    public static function parentKind(string $kind): ?string
    {
        return match ($kind) {
            'ASSESSMENT' => null,'ALERT' => 'ASSESSMENT','INTERVENTION' => 'ALERT','OUTCOME' => 'INTERVENTION',default => throw new \InvalidArgumentException('Tipo inválido')
        };
    }
    public static function assertParent(string $kind, ?string $parent): void
    {
        if (self::parentKind($kind) !== $parent) {
            throw new \InvalidArgumentException('Antecedente incompatible');
        }
    }
}
