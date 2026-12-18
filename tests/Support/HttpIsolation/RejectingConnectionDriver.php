<?php

declare(strict_types=1);

namespace App\Tests\Support\HttpIsolation;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\ServerVersionProvider;

final class RejectingConnectionDriver implements Driver
{
    private int $attemptCount = 0;

    public function connect(array $params): Connection
    {
        ++$this->attemptCount;

        throw new \RuntimeException(
            'PRICA HTTP isolation: database connection forbidden.'
        );
    }

    public function getDatabasePlatform(
        ServerVersionProvider $versionProvider
    ): AbstractPlatform {
        throw new \RuntimeException(
            'PRICA HTTP isolation: database platform resolution forbidden.'
        );
    }

    public function getExceptionConverter(): Driver\API\ExceptionConverter
    {
        throw new \RuntimeException(
            'PRICA HTTP isolation: exception converter unavailable.'
        );
    }

    public function attemptCount(): int
    {
        return $this->attemptCount;
    }
}
