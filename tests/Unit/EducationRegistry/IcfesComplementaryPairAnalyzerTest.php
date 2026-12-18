<?php

declare(strict_types=1);

namespace App\Tests\Unit\EducationRegistry;

use App\EducationRegistry\Infrastructure\Import\IcfesComplementaryPairAnalyzer;
use PHPUnit\Framework\TestCase;

final class IcfesComplementaryPairAnalyzerTest extends TestCase
{
    public function testPreservesComplementaryRowsWithoutMergingEvaluatedCounts(): void
    {
        $make = static function (int $row, int $evaluated, array $means): array {
            return [
                'row' => $row, 'source_sha256' => 'abc', 'source_file' => 'fixture.xlsx',
                'values' => array_merge([
                    'CODINST' => '001', 'CODIGODANE_SEDE' => '000123',
                    'JORNADA' => 'MAÑANA', 'PERIODO' => '20253', 'EVALUADO' => $evaluated,
                ], array_combine([
                    'PROMLECTURACRITICA', 'PROMMATEMATICA',
                    'PROMSOCIALESYCIUDADANAS', 'PROMCIENCIASNATURALES', 'PROMINGLES',
                ], $means)),
            ];
        };
        $records = [$make(8, 50, [50.0, 51.0, 52.0, 53.0, null]), $make(9, 47, [null, null, null, null, 54.0])];
        $result = (new IcfesComplementaryPairAnalyzer())->analyze($records);
        self::assertCount(1, $result['pairs']);
        self::assertSame([8, 9], $result['pairs'][0]['rows']);
        self::assertSame(['00001', '11110'], $result['pairs'][0]['patterns']);
        self::assertSame(0, $result['unpaired']);
        self::assertSame(50, $records[0]['values']['EVALUADO']);
        self::assertSame(47, $records[1]['values']['EVALUADO']);
    }
}
