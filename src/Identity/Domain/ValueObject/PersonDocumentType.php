<?php

declare(strict_types=1);

namespace App\Identity\Domain\ValueObject;

enum PersonDocumentType: string
{
    case RC = 'RC';
    case TI = 'TI';
    case CC = 'CC';
    case TE = 'TE';
    case CE = 'CE';
    case PA = 'PA';
    case DE = 'DE';
    case PEP = 'PEP';
    case PPT = 'PPT';

    public static function default(): self
    {
        return self::CC;
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::RC->value => 'Registro civil',
            self::TI->value => 'Tarjeta de identidad',
            self::CC->value => 'Cédula de ciudadanía',
            self::TE->value => 'Tarjeta de extranjería',
            self::CE->value => 'Cédula de extranjería',
            self::PA->value => 'Pasaporte',
            self::DE->value => 'Documento de identificación extranjero',
            self::PEP->value => 'Permiso Especial de Permanencia',
            self::PPT->value => 'Permiso por Protección Temporal',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function choices(): array
    {
        $choices = [];

        foreach (self::cases() as $type) {
            $choices[$type->value] = self::labels()[$type->value];
        }

        return $choices;
    }
}
