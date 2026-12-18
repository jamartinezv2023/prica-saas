<?php

declare(strict_types=1);

namespace App\Gid\Domain\Service;

final class SignificantExperiencePolicy
{
    public const PLANNED = 'PLANNED';
    public const IMPLEMENTING = 'IMPLEMENTING';
    public const EVALUATING = 'EVALUATING';
    public const SYSTEMATIZING = 'SYSTEMATIZING';
    public const COMPLETED = 'COMPLETED';
    public const MAX_REVISIONS = 50;

    private const STATES = [
        self::PLANNED, self::IMPLEMENTING, self::EVALUATING,
        self::SYSTEMATIZING, self::COMPLETED,
    ];

    public static function allowsTransition(?string $previous, string $next): bool
    {
        if ($previous === null) {
            return $next === self::PLANNED;
        }
        $index = array_search($previous, self::STATES, true);
        return $index !== false && $previous !== self::COMPLETED
            && ($next === $previous || $next === (self::STATES[$index + 1] ?? null));
    }

    public static function validSchedule(string $start, string $end, \DateTimeImmutable $periodStart, \DateTimeImmutable $periodEnd): bool
    {
        foreach ([$start, $end] as $value) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
                return false;
            }
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if ($date === false || $date->format('Y-m-d') !== $value) {
                return false;
            }
        }
        return $start <= $end && $start >= $periodStart->format('Y-m-d')
            && $end <= $periodEnd->format('Y-m-d');
    }

    /** @param array<string,string> $fields */
    public static function validContent(string $state, string $outcome, array $fields): bool
    {
        $index = array_search($state, self::STATES, true);
        if ($index === false) {
            return false;
        }
        $required = ['context', 'objective', 'action', 'justification', 'participants', 'innovation', 'indicator', 'evaluation'];
        if ($index >= 1) {
            $required[] = 'implementation';
        }
        if ($index >= 2) {
            $required[] = 'result';
            $required[] = 'evidence';
        }
        if ($index >= 3) {
            $required[] = 'reflection';
            $required[] = 'transfer';
        }
        foreach ($fields as $value) {
            if (strlen($value) > 2000 || preg_match('//u', $value) !== 1) {
                return false;
            }
        }
        foreach ($required as $key) {
            if (trim($fields[$key] ?? '') === '') {
                return false;
            }
        }
        return $index < 2 ? $outcome === 'PENDING' : in_array($outcome, ['ACHIEVED', 'PARTIAL', 'NOT_ACHIEVED'], true);
    }

    /** @param array<array-key,mixed> $details */
    public static function editable(array $details): bool
    {
        $state = $details['experience_status'] ?? self::PLANNED;
        $history = $details['_history'] ?? [];
        return is_string($state) && self::allowsTransition($state, $state)
            && is_array($history) && array_is_list($history) && count($history) < self::MAX_REVISIONS;
    }
}
