<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Migrations;

use App\Tests\Support\Database\IntegrationDatabaseContext;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;

final class MigrationsFromZeroTest extends TestCase
{
    private const EXPECTED_TABLES = [
        'academic_grades',
        'academic_groups',
        'academic_periods',
        'academic_years',
        'api_access_tokens',
        'audit_events',
        'campuses',
        'curriculum_area_applicabilities',
        'doctrine_migration_versions',
        'enrollments',
        'env_institutional_events',
        'env_institutional_files',
        'env_institutional_records',
        'evidence_academic_contexts',
        'evidence_files',
        'evidences',
        'gid_area_revisions',
        'gid_lesson_plan_revisions',
        'gid_lesson_plans',
        'gid_pedagogical_entries',
        'gid_weekly_follow_up_revisions',
        'gid_weekly_follow_ups',
        'gid_work_experience_offline_receipts',
        'gid_work_experience_supports',
        'gid_work_participants',
        'gid_work_records',
        'inclusion_piar_plans',
        'institutions',
        'mfa_recovery_codes',
        'permissions',
        'persons',
        'roles',
        'school_shifts',
        'students',
        'subject_areas',
        'subjects',
        'sync_journal',
        'teaching_assignments',
        'tenant_branding',
        'tenants',
        'tracking_records',
        'user_roles',
        'users',
    ];

    private const EXPECTED_VERSIONS = [
        'DoctrineMigrations\\Version20260801060054',
        'DoctrineMigrations\\Version20260805023917',
        'DoctrineMigrations\\Version20260808000100',
        'DoctrineMigrations\\Version20260813031000',
        'DoctrineMigrations\\Version20260818014000',
        'DoctrineMigrations\\Version20260818023000',
        'DoctrineMigrations\\Version20260912233634',
        'DoctrineMigrations\\Version20260913051227',
        'DoctrineMigrations\\Version20260913163415',
        'DoctrineMigrations\\Version20260917045608',
        'DoctrineMigrations\\Version20260921235809',
        'DoctrineMigrations\\Version20260927204305',
        'DoctrineMigrations\\Version20261003235000',
        'DoctrineMigrations\\Version20261004190000',
        'DoctrineMigrations\\Version20261019000100',
        'DoctrineMigrations\\Version20261124000100',
        'DoctrineMigrations\\Version20261124000200',
        'DoctrineMigrations\\Version20261124000300',
        'DoctrineMigrations\\Version20261124000400',
        'DoctrineMigrations\\Version20261208000100',
        'DoctrineMigrations\\Version20261208000200',
        'DoctrineMigrations\\Version20261209000100',
        'DoctrineMigrations\\Version20261209000200',
        'DoctrineMigrations\\Version20261216000100',
        'DoctrineMigrations\\Version20261216000200',
    ];

    public function testBuildsEmptyDatabaseUsingOnlyMigrations(): void
    {
        // start() can only claim a new, physically verified host-provisioned lease.
        $context = IntegrationDatabaseContext::start('prica_migrations');
        try {
            $pdo = $context->pdo();
            self::assertSame([], $this->tables($pdo));

            $context->migrate();
            self::assertSame(self::EXPECTED_TABLES, $this->tables($pdo));
            self::assertSame(self::EXPECTED_VERSIONS, $this->versions($pdo));

            $second = $context->symfony()->migrate();
            self::assertTrue($second->succeeded(), $second->combinedOutput());
            self::assertMatchesRegularExpression('/\bAlready at (?:the )?latest version\b/i', $second->combinedOutput());
            self::assertSame(self::EXPECTED_TABLES, $this->tables($pdo));
            self::assertSame(self::EXPECTED_VERSIONS, $this->versions($pdo));

            $status = $context->symfony()->migrationsStatus();
            self::assertTrue($status->succeeded(), $status->combinedOutput());
            self::assertMatchesRegularExpression('/\bAlready at (?:the )?latest version\b/i', $status->combinedOutput());

            $mapping = $context->symfony()->validateMapping();
            self::assertTrue($mapping->succeeded(), $mapping->combinedOutput());
            self::assertStringContainsString('The mapping files are correct', $mapping->combinedOutput());

            $guard = $context->executor()->run(
                ['bash', 'bin/check-schema-sync'],
                $context->symfonyEnvironment()->variables()
            );
            self::assertTrue($guard->succeeded(), $guard->combinedOutput());
            self::assertTrue(
                str_contains($guard->combinedOutput(), 'esquema Doctrine completamente sincronizado')
                || str_contains($guard->combinedOutput(), 'no existen diferencias estructurales'),
                $guard->combinedOutput()
            );
        } finally {
            $context->stop();
        }
    }

    /** @return list<string> */
    private function tables(PDO $pdo): array
    {
        $statement = $pdo->query(
            "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() "
            . "AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME"
        );
        self::assertInstanceOf(PDOStatement::class, $statement);

        return $this->strings($statement);
    }

    /** @return list<string> */
    private function versions(PDO $pdo): array
    {
        $statement = $pdo->query('SELECT version FROM doctrine_migration_versions ORDER BY version');
        self::assertInstanceOf(PDOStatement::class, $statement);

        return $this->strings($statement);
    }

    /** @return list<string> */
    private function strings(PDOStatement $statement): array
    {
        $values = [];
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $value) {
            self::assertIsString($value);
            $values[] = $value;
        }
        sort($values, SORT_STRING);
        return $values;
    }
}
