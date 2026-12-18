<?php

declare(strict_types=1);

namespace App\Tests\Unit\Academic\Application\Import;

use App\Academic\Application\Import\GroupRosterCsvContract;
use PHPUnit\Framework\TestCase;

final class GroupRosterCsvContractTest extends TestCase
{
    public function testExposesStableVersionedHeader(): void
    {
        self::assertSame('1.0', GroupRosterCsvContract::VERSION);
        self::assertSame(
            'codigo_estudiante,tipo_documento,numero_documento,nombres,apellidos,email',
            GroupRosterCsvContract::headerLine()
        );
        self::assertSame(
            'plantilla-matricula-grupo-v1.csv',
            GroupRosterCsvContract::filename()
        );
    }

    public function testTemplateUsesUtf8BomAndCanonicalHeader(): void
    {
        $content = GroupRosterCsvContract::templateContent();

        self::assertStringStartsWith("\xEF\xBB\xBF", $content);
        self::assertStringContainsString(
            GroupRosterCsvContract::headerLine() . "\r\n",
            $content
        );
        self::assertStringContainsString('Ana María', $content);
    }
}
