<?php

declare(strict_types=1);

namespace App\Tests\Unit\Gid;

use App\Gid\Domain\Service\ImprovementPlanPolicy;
use PHPUnit\Framework\TestCase;

final class ImprovementPlanPolicyTest extends TestCase
{
    public function testTransitionPolicy(): void
    {
        self::assertTrue(ImprovementPlanPolicy::allowsTransition(null, 'PLANNED'));
        self::assertFalse(ImprovementPlanPolicy::allowsTransition(null, 'IN_PROGRESS'));
        self::assertFalse(ImprovementPlanPolicy::allowsTransition('PLANNED', 'COMPLETED'));
        self::assertTrue(ImprovementPlanPolicy::allowsTransition('PLANNED', 'IN_PROGRESS'));
        self::assertTrue(ImprovementPlanPolicy::allowsTransition('IN_PROGRESS', 'IN_PROGRESS'));
        self::assertTrue(ImprovementPlanPolicy::allowsTransition('IN_PROGRESS', 'COMPLETED'));
        self::assertFalse(ImprovementPlanPolicy::allowsTransition('IN_PROGRESS', 'PLANNED'));
        self::assertFalse(ImprovementPlanPolicy::allowsTransition('COMPLETED', 'COMPLETED'));
    }

    public function testOutcomePolicy(): void
    {
        self::assertTrue(ImprovementPlanPolicy::validOutcome('PLANNED', 'PENDING'));
        self::assertTrue(ImprovementPlanPolicy::validOutcome('IN_PROGRESS', 'PENDING'));
        self::assertTrue(ImprovementPlanPolicy::validOutcome('COMPLETED', 'PARTIAL'));
        self::assertTrue(ImprovementPlanPolicy::validOutcome('COMPLETED', 'NOT_ACHIEVED'));
        self::assertTrue(ImprovementPlanPolicy::validOutcome('COMPLETED', 'ACHIEVED'));
        self::assertFalse(ImprovementPlanPolicy::validOutcome('COMPLETED', 'PENDING'));
        self::assertFalse(ImprovementPlanPolicy::validOutcome('PLANNED', 'ACHIEVED'));
        self::assertFalse(ImprovementPlanPolicy::validOutcome('UNKNOWN', 'PENDING'));
    }

    public function testReviewDateIsWithinPeriodAndNotPastWhenCreating(): void
    {
        $starts = new \DateTimeImmutable('2026-11-01');
        $ends = new \DateTimeImmutable('2026-11-30');
        $today = new \DateTimeImmutable('2026-11-15');
        self::assertTrue(ImprovementPlanPolicy::validReviewDate('2026-11-15', $starts, $ends, $today, true));
        self::assertTrue(ImprovementPlanPolicy::validReviewDate('2026-11-30', $starts, $ends, $today, true));
        self::assertFalse(ImprovementPlanPolicy::validReviewDate('2026-11-14', $starts, $ends, $today, true));
        self::assertTrue(ImprovementPlanPolicy::validReviewDate('2026-11-14', $starts, $ends, $today, false));
        self::assertFalse(ImprovementPlanPolicy::validReviewDate('2026-12-01', $starts, $ends, $today, false));
        self::assertFalse(ImprovementPlanPolicy::validReviewDate('2026-11-31', $starts, $ends, $today, true));
        self::assertFalse(ImprovementPlanPolicy::validReviewDate('2026-11-1', $starts, $ends, $today, true));
    }
}
