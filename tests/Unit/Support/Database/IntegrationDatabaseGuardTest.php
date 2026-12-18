<?php

declare(strict_types=1);

namespace App\Tests\Unit\Support\Database;

use App\Tests\Support\Database\IntegrationDatabaseGuard;
use PHPUnit\Framework\TestCase;

final class IntegrationDatabaseGuardTest extends TestCase
{
    public function testRejectsUnverifiedDestination(): void
    {
        $this->expectException(\RuntimeException::class);

        $this->expectExceptionMessage(
            'Integration database destination is not verified.'
        );

        IntegrationDatabaseGuard::rejectUnverifiedDestination();
    }
}
