<?php

declare(strict_types=1);

namespace App\EducationRegistry\Infrastructure\Import;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

final class IcfesAggregatedXlsxReader
{
    public const HEADERS = [
        'CODINST', 'CODIGODANE_SEDE', 'NOMBREINSTITUCION', 'CODIGOMUNICIPIO',
        'NOMBREMUNICIPIO', 'DEPARTAMENTO', 'CALENDARIO', 'NATURALEZA',
        'JORNADA', 'EVALUADO', 'PROMLECTURACRITICA', 'PROMMATEMATICA',
        'PROMSOCIALESYCIUDADANAS', 'PROMCIENCIASNATURALES', 'PROMINGLES',
        'DESVLECTURACRITICA', 'DESVMATEMATICA', 'DESVSOCIALESYCIUDADANAS',
        'DESVCIENCIASNATURALES', 'DESVINGLES', 'PERIODO',
    ];

    private const IDENTIFIERS = [
        'CODINST', 'CODIGODANE_SEDE', 'CODIGOMUNICIPIO', 'PERIODO',
    ];

    /** @return list<array{row: int, source_sha256: string, source_file: string, values: array<string, string|int|float|null>}> */
    public function read(string $path, string $expectedSha256): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('ICFES_SOURCE_UNREADABLE');
        }
        $sha = hash_file('sha256', $path);
        if ($sha === false || !hash_equals(strtolower($expectedSha256), strtolower($sha))) {
            throw new RuntimeException('ICFES_SOURCE_SHA256_MISMATCH');
        }
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(false); // preserve number formatting of identifiers
        $spreadsheet = $reader->load($path);
        try {
            if ($spreadsheet->getSheetCount() !== 1) {
                throw new RuntimeException('ICFES_UNEXPECTED_SHEET_COUNT');
            }
            $sheet = $spreadsheet->getSheet(0);
            foreach (self::HEADERS as $i => $header) {
                $actual = trim((string) $sheet->getCell([$i + 1, 7])->getValue());
                if ($actual !== $header) {
                    throw new RuntimeException('ICFES_HEADER_MISMATCH_AT_COLUMN_' . ($i + 1));
                }
            }
            $result = [];
            $last = $sheet->getHighestDataRow();
            for ($row = 8; $row <= $last; ++$row) {
                $values = [];
                $nonempty = false;
                foreach (self::HEADERS as $i => $header) {
                    $cell = $sheet->getCell([$i + 1, $row]);
                    $raw = $cell->getValue();
                    if ($raw === null || (is_string($raw) && trim($raw) === '')) {
                        $values[$header] = null;
                        continue;
                    }
                    $nonempty = true;
                    if (in_array($header, self::IDENTIFIERS, true)) {
                        if ($cell->getDataType() === DataType::TYPE_NUMERIC) {
                            // Numeric Excel cells can lose leading zeros unless a number format provides them.
                            $formatted = $cell->getFormattedValue();
                            $values[$header] = (string) $formatted;
                        } else {
                            $values[$header] = trim((string) $raw);
                        }
                    } elseif ($header === 'EVALUADO') {
                        if (!is_numeric($raw) || (float) $raw < 0 || floor((float) $raw) !== (float) $raw) {
                            throw new RuntimeException('ICFES_INVALID_EVALUADO_ROW_' . $row);
                        }
                        $values[$header] = (int) $raw;
                    } elseif (str_starts_with($header, 'PROM') || str_starts_with($header, 'DESV')) {
                        if (!is_numeric($raw) || !is_finite((float) $raw)) {
                            throw new RuntimeException('ICFES_INVALID_STATISTIC_ROW_' . $row);
                        }
                        $values[$header] = (float) $raw;
                    } else {
                        $values[$header] = trim((string) $raw);
                    }
                }
                if (!$nonempty) {
                    continue;
                }
                foreach (self::IDENTIFIERS as $identifier) {
                    if (($values[$identifier] ?? null) === null || $values[$identifier] === '') {
                        throw new RuntimeException('ICFES_MISSING_IDENTIFIER_ROW_' . $row);
                    }
                }
                $result[] = [
                    'row' => $row,
                    'source_sha256' => strtolower($sha),
                    'source_file' => basename($path),
                    'values' => $values,
                ];
            }
            return $result;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }
}
