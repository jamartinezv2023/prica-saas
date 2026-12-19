<?php

declare(strict_types=1);

namespace App\Tests\Support\Database;

final class IntegrationDatabaseGuard
{
    public static function rejectUnverifiedDestination(): never
    {
        throw new \RuntimeException(
            'Integration database destination is not verified.'
        );
    }
}
