<?php

declare(strict_types=1);

namespace App\Tests\Unit\Support\Database;

use App\Tests\Support\Database\TestDatabaseCredentials;
use PHPUnit\Framework\TestCase;

final class TestDatabaseCredentialsTest extends TestCase
{
    public function testGeneratesIndependentCredentials(): void
    {
        $first = TestDatabaseCredentials::generate(
            'prica_test'
        );

        $second = TestDatabaseCredentials::generate(
            'prica_test'
        );

        self::assertNotSame(
            $first->database(),
            $second->database()
        );

        self::assertNotSame(
            $first->username(),
            $second->username()
        );

        self::assertNotSame(
            $first->password(),
            $second->password()
        );

        self::assertLessThanOrEqual(
            64,
            mb_strlen(
                $first->database()
            )
        );

        self::assertLessThanOrEqual(
            32,
            mb_strlen(
                $first->username()
            )
        );
    }
}
