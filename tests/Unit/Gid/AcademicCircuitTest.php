<?php

declare(strict_types=1);

namespace App\Tests\Unit\Gid;

use App\Gid\Application\Service\AcademicCircuit;
use PHPUnit\Framework\TestCase;

final class AcademicCircuitTest extends TestCase
{
    public function testAlertIsClosedEnumeration(): void
    {
        foreach (['NONE','MONITOR','PRIORITY'] as $value) {
            self::assertTrue(AcademicCircuit::validAlert($value));
        }
        self::assertFalse(AcademicCircuit::validAlert(''));
        self::assertFalse(AcademicCircuit::validAlert('URGENT'));
    }

    public function testSourceRequiresExactScopeAndParticipants(): void
    {
        self::assertTrue(AcademicCircuit::sameParticipants('individual', ['a'], 'individual', ['a']));
        self::assertTrue(AcademicCircuit::sameParticipants('selected', ['a','b'], 'selected', ['b','a']));
        self::assertFalse(AcademicCircuit::sameParticipants('selected', ['a','b'], 'selected', ['a']));
        self::assertFalse(AcademicCircuit::sameParticipants('individual', ['a'], 'selected', ['a']));
        self::assertTrue(AcademicCircuit::sameParticipants('group', [], 'group', []));
        self::assertFalse(AcademicCircuit::sameParticipants('group', [], 'selected', ['a']));
    }

    public function testEvidenceRequiresExactPeriodAndScope(): void
    {
        $choices = [
            'individual' => ['title' => 'A','period' => '1','enrollment' => 'a'],
            'group' => ['title' => 'B','period' => '1','enrollment' => null],
        ];
        self::assertTrue(AcademicCircuit::allowsEvidence($choices, 'individual', '1', 'individual', ['a']));
        self::assertFalse(AcademicCircuit::allowsEvidence($choices, 'individual', '1', 'individual', ['b']));
        self::assertFalse(AcademicCircuit::allowsEvidence($choices, 'individual', '1', 'selected', ['a','b']));
        self::assertFalse(AcademicCircuit::allowsEvidence($choices, 'individual', '1', 'group', []));
        self::assertFalse(AcademicCircuit::allowsEvidence($choices, 'group', '2', 'group', []));
        self::assertTrue(AcademicCircuit::allowsEvidence($choices, 'group', '1', 'group', []));
        self::assertFalse(AcademicCircuit::allowsEvidence($choices, 'forged', '1', 'group', []));
    }
}
