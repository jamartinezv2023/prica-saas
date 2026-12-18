<?php

declare(strict_types=1);

namespace App\Tests\Integration\EducationRegistry;

use App\EducationRegistry\Infrastructure\Import\IcfesAggregatedXlsxReader;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class IcfesAggregatedXlsxReaderTest extends TestCase
{
    public function testReadsSyntheticSourceAndPreservesProvenanceAndMissingValues(): void
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        foreach (IcfesAggregatedXlsxReader::HEADERS as $i => $name) {
            $sheet->setCellValue([$i + 1, 7], $name);
        }
        $data = [
            'CODINST' => '00042', 'CODIGODANE_SEDE' => '001234567890',
            'NOMBREINSTITUCION' => 'Prueba', 'CODIGOMUNICIPIO' => '00123',
            'NOMBREMUNICIPIO' => 'Municipio', 'DEPARTAMENTO' => 'Departamento',
            'CALENDARIO' => 'A', 'NATURALEZA' => 'OFICIAL', 'JORNADA' => 'MAÑANA',
            'EVALUADO' => 12, 'PROMLECTURACRITICA' => 51.2,
            'PROMMATEMATICA' => 52.1, 'PROMSOCIALESYCIUDADANAS' => 49.0,
            'PROMCIENCIASNATURALES' => 50.0, 'PROMINGLES' => null,
            'DESVLECTURACRITICA' => 9.0, 'DESVMATEMATICA' => 8.0,
            'DESVSOCIALESYCIUDADANAS' => 7.0, 'DESVCIENCIASNATURALES' => 6.0,
            'DESVINGLES' => null, 'PERIODO' => '20253',
        ];
        foreach (IcfesAggregatedXlsxReader::HEADERS as $i => $name) {
            if ($data[$name] === null) {
                continue;
            }
            if (in_array($name, ['CODINST', 'CODIGODANE_SEDE', 'CODIGOMUNICIPIO', 'PERIODO'], true)) {
                $sheet->getCell([$i + 1, 8])->setValueExplicit($data[$name], DataType::TYPE_STRING);
            } else {
                $sheet->setCellValue([$i + 1, 8], $data[$name]);
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'icfes_');
        self::assertIsString($path);
        try {
            (new Xlsx($book))->save($path);
            $sha = hash_file('sha256', $path);
            self::assertIsString($sha);
            $records = (new IcfesAggregatedXlsxReader())->read($path, $sha);
            self::assertCount(1, $records);
            self::assertSame(8, $records[0]['row']);
            self::assertSame('00042', $records[0]['values']['CODINST']);
            self::assertSame('001234567890', $records[0]['values']['CODIGODANE_SEDE']);
            self::assertSame(12, $records[0]['values']['EVALUADO']);
            self::assertNull($records[0]['values']['PROMINGLES']);
            self::assertSame($sha, $records[0]['source_sha256']);
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('ICFES_SOURCE_SHA256_MISMATCH');
            (new IcfesAggregatedXlsxReader())->read($path, str_repeat('0', 64));
        } finally {
            $book->disconnectWorksheets();
            @unlink($path);
        }
    }
}
