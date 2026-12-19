<?php

declare(strict_types=1);

namespace App\EducationRegistry\Infrastructure\Import;

final class IcfesComplementaryPairAnalyzer
{
    private const MEANS = [
        'PROMLECTURACRITICA', 'PROMMATEMATICA',
        'PROMSOCIALESYCIUDADANAS', 'PROMCIENCIASNATURALES', 'PROMINGLES',
    ];

    /** @param list<array{row:int,source_sha256:string,source_file:string,values:array<string,string|int|float|null>}> $records
     * @return array{pairs: list<array{rows: list<int>, patterns: list<string>}>, unpaired: int}
     */
    public function analyze(array $records): array
    {
        $groups = [];
        foreach ($records as $record) {
            $v = $record['values'];
            $key = json_encode([$v['CODINST'], $v['CODIGODANE_SEDE'], $v['JORNADA'], $v['PERIODO']], JSON_THROW_ON_ERROR);
            $groups[$key][] = $record;
        }
        $pairs = [];
        $unpaired = 0;
        foreach ($groups as $group) {
            if (count($group) !== 2) {
                $unpaired += count($group);
                continue;
            }
            $patterns = [];
            foreach ($group as $record) {
                $pattern = '';
                foreach (self::MEANS as $mean) {
                    $pattern .= $record['values'][$mean] === null ? '0' : '1';
                }
                $patterns[] = $pattern;
            }
            sort($patterns, SORT_STRING);
            if ($patterns === ['00001', '11110']) {
                $pairs[] = [
                    'rows' => [$group[0]['row'], $group[1]['row']],
                    'patterns' => $patterns,
                ];
            } else {
                $unpaired += 2;
            }
        }
        return ['pairs' => $pairs, 'unpaired' => $unpaired];
    }
}
