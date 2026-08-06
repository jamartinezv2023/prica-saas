<?php

declare(strict_types=1);

namespace App\Tests\Unit\Support\Database;

use App\Tests\Support\Database\TestRunId;
use PHPUnit\Framework\TestCase;

final class TestRunIdTest extends TestCase
{
    public function testGeneratesUniqueDatabaseSafeIdentifiers(): void
    {
        $first = TestRunId::generate(
            'PRICA Integration'
        );

        $second = TestRunId::generate(
            'PRICA Integration'
        );

        self::assertNotSame(
            $first->value(),
            $second->value()
        );

        self::assertMatchesRegularExpression(
            '/^prica_integration_[a-zA-Z0-9_]+$/',
            $first->value()
        );

        self::assertLessThanOrEqual(
            64,
            mb_strlen(
                $first->value()
            )
        );
    }

    public function testRejectsEmptyPrefix(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        TestRunId::generate(
            '---'
        );
    }
}
