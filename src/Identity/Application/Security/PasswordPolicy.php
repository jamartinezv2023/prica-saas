<?php

declare(strict_types=1);

namespace App\Identity\Application\Security;

final class PasswordPolicy
{
    /**
     * @return list<string>
     */
    public function violations(
        string $plainPassword,
        string $userIdentifier
    ): array {
        $violations = [];
        $length = mb_strlen($plainPassword);

        if ($length < 12) {
            $violations[] = 'La contraseña debe tener al menos 12 caracteres.';
        }

        if ($length > 128) {
            $violations[] = 'La contraseña no puede superar 128 caracteres.';
        }

        if (1 !== preg_match('/[A-ZÁÉÍÓÚÑ]/u', $plainPassword)) {
            $violations[] = 'Debe incluir al menos una letra mayúscula.';
        }

        if (1 !== preg_match('/[a-záéíóúñ]/u', $plainPassword)) {
            $violations[] = 'Debe incluir al menos una letra minúscula.';
        }

        if (1 !== preg_match('/\d/u', $plainPassword)) {
            $violations[] = 'Debe incluir al menos un número.';
        }

        if (1 !== preg_match('/[^\p{L}\p{N}\s]/u', $plainPassword)) {
            $violations[] = 'Debe incluir al menos un carácter especial.';
        }

        if (hash_equals('Palmira*2026', $plainPassword)) {
            $violations[] = 'Debe reemplazar la contraseña temporal.';
        }

        $localPart = mb_strtolower(
            explode('@', mb_strtolower($userIdentifier), 2)[0]
        );
        $lower = mb_strtolower($plainPassword);

        if (
            mb_strlen($localPart) >= 4
            && str_contains($lower, $localPart)
        ) {
            $violations[] = 'La contraseña no debe contener su usuario.';
        }

        foreach ([
            'password',
            'contrasena',
            'contraseña',
            '123456',
            'qwerty',
            'sagradafamilia',
        ] as $forbidden) {
            if (str_contains($lower, $forbidden)) {
                $violations[] = 'La contraseña contiene una secuencia no permitida.';
                break;
            }
        }

        return array_values(array_unique($violations));
    }
}
