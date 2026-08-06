<?php

declare(strict_types=1);

namespace App\Tests\Support\Database;

use PHPUnit\Framework\TestCase;

abstract class DatabaseIntegrationTestCase extends TestCase
{
    private ?IntegrationDatabaseContext $databaseContext = null;

    protected function databaseContext(
        string $prefix = 'prica_integration'
    ): IntegrationDatabaseContext {
        if (null === $this->databaseContext) {
            $this->databaseContext =
                IntegrationDatabaseContext::start(
                    $prefix
                );
        }

        return $this->databaseContext;
    }

    protected function migratedDatabaseContext(
        string $prefix = 'prica_integration'
    ): IntegrationDatabaseContext {
        $context = $this->databaseContext(
            $prefix
        );

        $context->migrate();

        return $context;
    }

    protected function tearDown(): void
    {
        try {
            $this->databaseContext?->stop();
        } finally {
            $this->databaseContext = null;

            parent::tearDown();
        }
    }
}
