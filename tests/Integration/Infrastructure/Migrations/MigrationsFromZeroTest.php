<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Migrations;

use App\Tests\Support\Database\CommandRunner;
use App\Tests\Support\Database\MariaDBConnection;
use App\Tests\Support\Database\MariaDBTestEnvironment;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;

final class MigrationsFromZeroTest extends TestCase
{
    private const DATABASE = 'prica_migrations_test';

    private const USERNAME = 'prica_migrations';

    private const PASSWORD = 'prica_migrations_password';

    /**
     * @var list<string>
     */
    private const EXPECTED_TABLES = [
        'academic_periods',
        'academic_years',
        'audit_events',
        'campuses',
        'doctrine_migration_versions',
        'evidence_files',
        'evidences',
        'institutions',
        'mfa_recovery_codes',
        'permissions',
        'persons',
        'roles',
        'subject_areas',
        'sync_journal',
        'tenant_branding',
        'tenants',
        'user_roles',
        'users',
    ];

    public function testBuildsEmptyDatabaseUsingOnlyMigrations(): void
    {
        $environment = MariaDBTestEnvironment::start(
            self::DATABASE,
            self::USERNAME,
            self::PASSWORD
        );

        try {
            $connection = $environment->connection();
            $pdo = $environment->pdo();
            $runner = new CommandRunner();

            self::assertSame(
                [],
                $this->readApplicationTables($pdo),
                'La base efímera debe comenzar sin tablas de aplicación.'
            );

            $firstMigration = $runner->run(
                [
                    'php',
                    'bin/console',
                    'doctrine:migrations:migrate',
                    '--no-interaction',
                    '--allow-no-migration',
                    '--env=test',
                ],
                $this->commandEnvironment($connection)
            );

            self::assertTrue(
                $firstMigration->succeeded(),
                $firstMigration->combinedOutput()
            );

            $tables = $this->readApplicationTables(
                $pdo
            );

            foreach (self::EXPECTED_TABLES as $expectedTable) {
                self::assertContains(
                    $expectedTable,
                    $tables,
                    sprintf(
                        'La migración no creó la tabla "%s".',
                        $expectedTable
                    )
                );
            }

            self::assertSame(
                self::EXPECTED_TABLES,
                $tables,
                'Las migraciones produjeron tablas inesperadas o faltantes.'
            );

            $secondMigration = $runner->run(
                [
                    'php',
                    'bin/console',
                    'doctrine:migrations:migrate',
                    '--no-interaction',
                    '--allow-no-migration',
                    '--env=test',
                ],
                $this->commandEnvironment($connection)
            );

            self::assertTrue(
                $secondMigration->succeeded(),
                $secondMigration->combinedOutput()
            );

            $migrationStatus = $runner->run(
                [
                    'php',
                    'bin/console',
                    'doctrine:migrations:status',
                    '--env=test',
                ],
                $this->commandEnvironment($connection)
            );

            self::assertTrue(
                $migrationStatus->succeeded(),
                $migrationStatus->combinedOutput()
            );

            self::assertStringContainsString(
                'Already at latest version',
                $migrationStatus->combinedOutput()
            );

            $mappingValidation = $runner->run(
                [
                    'php',
                    'bin/console',
                    'doctrine:schema:validate',
                    '--skip-sync',
                    '--env=test',
                ],
                $this->commandEnvironment($connection)
            );

            self::assertTrue(
                $mappingValidation->succeeded(),
                $mappingValidation->combinedOutput()
            );

            self::assertStringContainsString(
                'The mapping files are correct',
                $mappingValidation->combinedOutput()
            );

            $schemaGuard = $runner->run(
                [
                    'bash',
                    'bin/check-schema-sync',
                ],
                $this->commandEnvironment($connection)
            );

            self::assertTrue(
                $schemaGuard->succeeded(),
                $schemaGuard->combinedOutput()
            );

            self::assertStringContainsString(
                'no existen diferencias estructurales',
                $schemaGuard->combinedOutput()
            );
        } finally {
            $environment->stop();
        }
    }

    /**
     * @return array<string, string>
     */
    private function commandEnvironment(
        MariaDBConnection $connection
    ): array {
        return [
            'APP_ENV' => 'test',
            'APP_DEBUG' => '0',
            'DATABASE_URL' => $connection->databaseUrl(),
        ];
    }

    /**
     * @return list<string>
     */
    private function readApplicationTables(PDO $pdo): array
    {
        $statement = $pdo->query(
            <<<'SQL'
                SELECT TABLE_NAME
                FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_TYPE = 'BASE TABLE'
                ORDER BY TABLE_NAME
                SQL
        );

        self::assertInstanceOf(
            PDOStatement::class,
            $statement
        );

        $rows = $statement->fetchAll(
            PDO::FETCH_COLUMN
        );

        self::assertIsArray($rows);

        $tables = array_values(
            array_filter(
                $rows,
                static fn(mixed $table): bool => is_string($table)
            )
        );

        sort($tables);

        return $tables;
    }
}
