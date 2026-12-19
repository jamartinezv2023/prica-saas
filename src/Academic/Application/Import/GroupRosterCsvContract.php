<?php

declare(strict_types=1);

namespace App\Academic\Application\Import;

final class GroupRosterCsvContract
{
    public const VERSION = '1.0';

    /**
     * @var list<string>
     */
    public const HEADER = [
        'codigo_estudiante',
        'tipo_documento',
        'numero_documento',
        'nombres',
        'apellidos',
        'email',
    ];

    public static function headerLine(): string
    {
        return implode(',', self::HEADER);
    }

    public static function filename(): string
    {
        return 'plantilla-matricula-grupo-v1.csv';
    }

    public static function templateContent(): string
    {
        return "\xEF\xBB\xBF"
            . self::headerLine()
            . "\r\n"
            . "EST-0001,TI,1000000001,Ana María,Pérez Gómez,ana@example.edu.co\r\n";
    }
}
