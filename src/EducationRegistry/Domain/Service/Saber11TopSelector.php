<?php

declare(strict_types=1);

namespace App\EducationRegistry\Domain\Service;

/**
 * Pure selection logic. Inputs must already be reconciled with official source identifiers.
 *
 * @phpstan-type Candidate array{etc:string, sector:string, application:string, establishment:string, average:float|int, evaluated:int}
 */
final class Saber11TopSelector
{
    /**
     * @param list<array<string, mixed>> $candidates
     * @return list<array<string, mixed>>
     */
    public function select(array $candidates, int $limit = 10, int $minimumEvaluated = 1): array
    {
        if ($limit < 1 || $minimumEvaluated < 1) {
            throw new \InvalidArgumentException('Limit and minimum evaluated must be positive.');
        }

        $groups = [];
        $seen = [];
        foreach ($candidates as $candidate) {
            foreach (['etc', 'sector', 'application', 'establishment', 'average', 'evaluated'] as $field) {
                if (!array_key_exists($field, $candidate)) {
                    throw new \InvalidArgumentException('Missing field: ' . $field);
                }
            }
            foreach (['etc', 'sector', 'application', 'establishment'] as $field) {
                if (!is_string($candidate[$field]) || trim($candidate[$field]) === '') {
                    throw new \InvalidArgumentException('Invalid field: ' . $field);
                }
                $candidate[$field] = trim($candidate[$field]);
            }
            if (!in_array($candidate['sector'], ['OFFICIAL', 'NON_OFFICIAL'], true)) {
                throw new \InvalidArgumentException('Unsupported sector.');
            }
            if (!is_int($candidate['evaluated']) || $candidate['evaluated'] < 0) {
                throw new \InvalidArgumentException('Invalid evaluated count.');
            }
            if ((!is_int($candidate['average']) && !is_float($candidate['average']))
                || !is_finite((float) $candidate['average'])
                || $candidate['average'] < 0 || $candidate['average'] > 500) {
                throw new \InvalidArgumentException('Invalid average.');
            }
            $key = json_encode([$candidate['etc'], $candidate['sector'], $candidate['application'], $candidate['establishment']], JSON_THROW_ON_ERROR);
            if (isset($seen[$key])) {
                throw new \InvalidArgumentException('Duplicate establishment in application and sector.');
            }
            $seen[$key] = true;
            if ($candidate['evaluated'] < $minimumEvaluated) {
                continue;
            }
            $groupKey = json_encode([$candidate['etc'], $candidate['sector'], $candidate['application']], JSON_THROW_ON_ERROR);
            $groups[$groupKey][] = $candidate;
        }

        ksort($groups, SORT_STRING);
        $result = [];
        foreach ($groups as $rows) {
            usort($rows, static function (array $a, array $b): int {
                return ($b['average'] <=> $a['average'])
                    ?: strcmp($a['establishment'], $b['establishment']);
            });
            $cutoff = isset($rows[$limit - 1]) ? $rows[$limit - 1]['average'] : null;
            foreach ($rows as $index => $row) {
                if ($index >= $limit && ($cutoff === null || $row['average'] !== $cutoff)) {
                    break;
                }
                $result[] = $row;
            }
        }
        return $result;
    }
}
