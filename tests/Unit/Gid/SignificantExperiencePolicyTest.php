<?php

declare(strict_types=1);

namespace App\Tests\Unit\Gid;

use App\Gid\Domain\Service\SignificantExperiencePolicy as Policy;
use PHPUnit\Framework\TestCase;

final class SignificantExperiencePolicyTest extends TestCase
{
    /** @return array<string,string> */
    private function planning(): array
    {
        return array_fill_keys(['context','objective','action','justification','participants','innovation','indicator','evaluation'], 'Synthetic');
    }

    public function testTransitionsAreSequentialAndClosureIsImmutable(): void
    {
        $states = ['PLANNED','IMPLEMENTING','EVALUATING','SYSTEMATIZING','COMPLETED'];
        foreach ($states as $i => $old) {
            self::assertSame($i === 0, Policy::allowsTransition(null, $old));
            foreach ($states as $j => $new) {
                self::assertSame($i < 4 && ($j === $i || $j === $i + 1), Policy::allowsTransition($old, $new));
            }
        }
        self::assertFalse(Policy::allowsTransition('UNKNOWN', 'PLANNED'));
    }

    public function testContentIsProgressiveAndEvaluationIsExplicit(): void
    {
        $fields = $this->planning();
        self::assertTrue(Policy::validContent('PLANNED', 'PENDING', $fields));
        self::assertFalse(Policy::validContent('PLANNED', 'ACHIEVED', $fields));
        self::assertFalse(Policy::validContent('PLANNED', 'PENDING', array_replace($fields, ['context' => '  '])));
        self::assertFalse(Policy::validContent('PLANNED', 'PENDING', array_replace($fields, ['action' => str_repeat('x', 2001)])));
        self::assertFalse(Policy::validContent('IMPLEMENTING', 'PENDING', $fields));
        $fields['implementation'] = 'Activities performed';
        self::assertTrue(Policy::validContent('IMPLEMENTING', 'PENDING', $fields));
        self::assertFalse(Policy::validContent('EVALUATING', 'PARTIAL', $fields));
        $fields['result'] = 'Observed results';
        $fields['evidence'] = 'Evidence description';
        self::assertFalse(Policy::validContent('EVALUATING', 'PENDING', $fields));
        self::assertTrue(Policy::validContent('EVALUATING', 'NOT_ACHIEVED', $fields));
        self::assertFalse(Policy::validContent('SYSTEMATIZING', 'PARTIAL', $fields));
        $fields['reflection'] = 'Lessons';
        $fields['transfer'] = 'Transfer conditions';
        self::assertTrue(Policy::validContent('SYSTEMATIZING', 'PARTIAL', $fields));
        self::assertTrue(Policy::validContent('COMPLETED', 'PARTIAL', $fields));
        self::assertFalse(Policy::validContent('COMPLETED', 'PENDING', $fields));
        self::assertFalse(Policy::validContent('OTHER', 'PENDING', $fields));
    }

    public function testCalendarAndLegacyRevisionBoundaries(): void
    {
        $start = new \DateTimeImmutable('2026-02-01');
        $end = new \DateTimeImmutable('2026-04-30');
        self::assertTrue(Policy::validSchedule('2026-02-01', '2026-04-30', $start, $end));
        self::assertFalse(Policy::validSchedule('2026-02-30', '2026-04-30', $start, $end));
        self::assertFalse(Policy::validSchedule('2026-04-01', '2026-03-01', $start, $end));
        self::assertFalse(Policy::validSchedule('2026-01-31', '2026-04-30', $start, $end));
        self::assertFalse(Policy::validSchedule('2026-02-01', '2026-05-01', $start, $end));
        self::assertTrue(Policy::editable([]));
        self::assertFalse(Policy::editable(['experience_status' => 'COMPLETED']));
        self::assertFalse(Policy::editable(['experience_status' => []]));
        self::assertFalse(Policy::editable(['_history' => 'bad']));
        self::assertFalse(Policy::editable(['_history' => array_fill(0, 50, [])]));
    }
}
