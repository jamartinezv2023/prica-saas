<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Environment;

use App\Tests\Support\Database\DatabaseIntegrationTestCase;
use App\Tests\Support\Database\IntegrationDatabaseContext;
use PDOStatement;

final class ReproducibleDatabaseEnvironmentTest extends
    DatabaseIntegrationTestCase
{
    public function testCreatesUniqueMigratedDatabasePerExecution(): void
    {
        $context = $this->migratedDatabaseContext(
            'prica_reproducible'
        );

        $credentials = $context->credentials();

        self::assertStringStartsWith(
            'prica_reproducible_',
            $credentials->database()
        );

        $statement = $context
            ->pdo()
            ->query(
                <<<'SQL'
                    SELECT COUNT(*)
                    FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA = DATABASE()
                      AND TABLE_TYPE = 'BASE TABLE'
                    SQL
            );

        self::assertInstanceOf(
            PDOStatement::class,
            $statement
        );

        $tableCount = $statement->fetchColumn();

        self::assertIsNumeric(
            $tableCount
        );

        self::assertGreaterThanOrEqual(
            17,
            (int) $tableCount
        );

        $variables = $context
            ->symfonyEnvironment()
            ->variables();

        self::assertSame(
            'test',
            $variables['APP_ENV']
        );

        self::assertSame(
            '0',
            $variables['APP_DEBUG']
        );

        self::assertStringContainsString(
            $credentials->database(),
            $variables['DATABASE_URL']
        );

        self::assertStringNotContainsString(
            'pricacom_udea_test',
            $variables['DATABASE_URL']
        );
    }

    public function testTwoContextsNeverShareDatabaseOrPort(): void
    {
        $first = IntegrationDatabaseContext::start(
            'prica_isolation'
        );

        try {
            $second = IntegrationDatabaseContext::start(
                'prica_isolation'
            );

            try {
                self::assertNotSame(
                    $first->credentials()->database(),
                    $second->credentials()->database()
                );

                self::assertNotSame(
                    $first->credentials()->username(),
                    $second->credentials()->username()
                );

                self::assertNotSame(
                    $first->credentials()->password(),
                    $second->credentials()->password()
                );

                self::assertNotSame(
                    $first->connection()->port(),
                    $second->connection()->port()
                );

                self::assertNotSame(
                    $first
                        ->symfonyEnvironment()
                        ->variables()['DATABASE_URL'],
                    $second
                        ->symfonyEnvironment()
                        ->variables()['DATABASE_URL']
                );
            } finally {
                $second->stop();
            }
        } finally {
            $first->stop();
        }
    }
}
