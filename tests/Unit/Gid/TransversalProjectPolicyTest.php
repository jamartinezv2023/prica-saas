<?php

declare(strict_types=1);

namespace App\Tests\Unit\Gid;

use App\Gid\Domain\Service\TransversalProjectPolicy as Policy;
use PHPUnit\Framework\TestCase;

final class TransversalProjectPolicyTest extends TestCase
{
    public function testProgressAndOutcomeAreIndependentAndCanonical(): void
    {
        self::assertTrue(Policy::validProgress('PLANNED', '0', 'PENDING'));
        self::assertTrue(Policy::validProgress('IN_PROGRESS', '45', 'PENDING'));
        self::assertTrue(Policy::validProgress('COMPLETED', '100', 'PARTIAL'));
        self::assertTrue(Policy::validProgress('COMPLETED', '100', 'NOT_ACHIEVED'));
        foreach ([
            ['PLANNED','1','PENDING'], ['IN_PROGRESS','100','PENDING'],
            ['IN_PROGRESS','-1','PENDING'], ['IN_PROGRESS','01','PENDING'],
            ['IN_PROGRESS','1.5','PENDING'], ['IN_PROGRESS','101','PENDING'],
            ['IN_PROGRESS','45','ACHIEVED'], ['COMPLETED','99','ACHIEVED'],
            ['COMPLETED','100','PENDING'], ['OTHER','0','PENDING'],
        ] as [$status,$progress,$outcome]) {
            self::assertFalse(Policy::validProgress($status, $progress, $outcome));
        }
    }

    public function testForwardOnlyLifecycleAndProgress(): void
    {
        self::assertTrue(Policy::allowsTransition(null, 'PLANNED', '0', '0'));
        self::assertTrue(Policy::allowsTransition('PLANNED', 'IN_PROGRESS', '0', '10'));
        self::assertTrue(Policy::allowsTransition('IN_PROGRESS', 'IN_PROGRESS', '10', '40'));
        self::assertTrue(Policy::allowsTransition('IN_PROGRESS', 'COMPLETED', '40', '100'));
        self::assertFalse(Policy::allowsTransition(null, 'IN_PROGRESS', '0', '10'));
        self::assertFalse(Policy::allowsTransition('PLANNED', 'COMPLETED', '0', '100'));
        self::assertFalse(Policy::allowsTransition('IN_PROGRESS', 'PLANNED', '40', '0'));
        self::assertFalse(Policy::allowsTransition('IN_PROGRESS', 'IN_PROGRESS', '40', '39'));
        self::assertFalse(Policy::allowsTransition('COMPLETED', 'COMPLETED', '100', '100'));
        self::assertFalse(Policy::allowsTransition('IN_PROGRESS', 'COMPLETED', 'bad', '100'));
    }

    public function testScheduleMustBeRealOrderedAndInsidePeriod(): void
    {
        $start = new \DateTimeImmutable('2026-02-01');
        $end = new \DateTimeImmutable('2026-04-30');
        self::assertTrue(Policy::validSchedule('2026-02-01', '2026-04-30', $start, $end));
        self::assertTrue(Policy::validSchedule('2026-02-03', '2026-02-03', $start, $end));
        self::assertFalse(Policy::validSchedule('2026-02-30', '2026-04-30', $start, $end));
        self::assertFalse(Policy::validSchedule('2026-03-01', '2026-02-01', $start, $end));
        self::assertFalse(Policy::validSchedule('2026-01-31', '2026-04-30', $start, $end));
        self::assertFalse(Policy::validSchedule('2026-02-01', '2026-05-01', $start, $end));
        self::assertFalse(Policy::validSchedule('2026-2-01', '2026-04-30', $start, $end));
    }
}
