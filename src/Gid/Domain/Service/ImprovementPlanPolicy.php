<?php

declare(strict_types=1);

namespace App\Gid\Domain\Service;

final class ImprovementPlanPolicy
{
    public const PLANNED = 'PLANNED';
    public const IN_PROGRESS = 'IN_PROGRESS';
    public const COMPLETED = 'COMPLETED';
    public const MAX_REVISIONS = 50;

    public static function allowsTransition(?string $previous, string $next): bool
    {
        return match ($previous) {
            null => $next === self::PLANNED,
            self::PLANNED => in_array($next, [self::PLANNED, self::IN_PROGRESS], true),
            self::IN_PROGRESS => in_array($next, [self::IN_PROGRESS, self::COMPLETED], true),
            default => false,
        };
    }

    public static function validOutcome(string $status, string $outcome): bool
    {
        return match ($status) {
            self::PLANNED, self::IN_PROGRESS => $outcome === 'PENDING',
            self::COMPLETED => in_array($outcome, ['ACHIEVED', 'PARTIAL', 'NOT_ACHIEVED'], true),
            default => false,
        };
    }

    public static function validReviewDate(
        string $value,
        \DateTimeImmutable $starts,
        \DateTimeImmutable $ends,
        \DateTimeImmutable $today,
        bool $creating
    ): bool {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            return false;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            return false;
        }
        return $date >= $starts->setTime(0, 0) && $date <= $ends->setTime(0, 0)
            && (!$creating || $date >= $today->setTime(0, 0));
    }
}
