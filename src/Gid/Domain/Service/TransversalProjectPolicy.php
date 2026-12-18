<?php

declare(strict_types=1);

namespace App\Gid\Domain\Service;

final class TransversalProjectPolicy
{
    public const PLANNED = 'PLANNED';
    public const IN_PROGRESS = 'IN_PROGRESS';
    public const COMPLETED = 'COMPLETED';
    public const MAX_REVISIONS = 50;

    public static function validProgress(string $status, string $progress, string $outcome): bool
    {
        if (preg_match('/^(?:0|[1-9][0-9]?|100)$/D', $progress) !== 1) {
            return false;
        }
        return match ($status) {
            self::PLANNED => $progress === '0' && $outcome === 'PENDING',
            self::IN_PROGRESS => (int) $progress < 100 && $outcome === 'PENDING',
            self::COMPLETED => $progress === '100' && in_array($outcome, ['ACHIEVED', 'PARTIAL', 'NOT_ACHIEVED'], true),
            default => false,
        };
    }

    public static function allowsTransition(?string $previous, string $next, string $oldProgress, string $newProgress): bool
    {
        if (preg_match('/^(?:0|[1-9][0-9]?|100)$/D', $oldProgress) !== 1
            || preg_match('/^(?:0|[1-9][0-9]?|100)$/D', $newProgress) !== 1
            || (int) $newProgress < (int) $oldProgress) {
            return false;
        }
        return match ($previous) {
            null => $next === self::PLANNED && $newProgress === '0',
            self::PLANNED => in_array($next, [self::PLANNED, self::IN_PROGRESS], true),
            self::IN_PROGRESS => in_array($next, [self::IN_PROGRESS, self::COMPLETED], true),
            default => false,
        };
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
        return $start <= $end && $start >= $periodStart->format('Y-m-d') && $end <= $periodEnd->format('Y-m-d');
    }
}
