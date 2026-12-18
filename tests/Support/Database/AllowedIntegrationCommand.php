<?php

declare(strict_types=1);

namespace App\Tests\Support\Database;

final class AllowedIntegrationCommand
{
    /** @param list<string> $arguments */
    public static function console(array $arguments): bool
    {
        return in_array($arguments, [
            ['doctrine:migrations:migrate', '--no-interaction', '--allow-no-migration', '--env=test'],
            ['doctrine:migrations:status', '--env=test'],
            ['doctrine:schema:validate', '--skip-sync', '--env=test'],
            ['doctrine:schema:update', '--dump-sql', '--no-interaction'],
            ['cache:clear', '--no-warmup', '--env=test'],
        ], true);
    }

    /** @param list<string> $command */
    public static function probe(array $command): bool
    {
        return in_array($command, [
            ['php', 'tests/Integration/Infrastructure/Domain/domain-persistence-probe.php'],
            ['php', 'tests/Integration/Infrastructure/Identity/api-access-token-persistence-probe.php'],
            ['php', 'tests/Integration/Infrastructure/Sync/atomic-sync-rollback-probe.php'],
            ['php', 'tests/Integration/Infrastructure/Sync/doctrine-sync-change-feed-probe.php'],
            ['php', 'tests/Integration/Infrastructure/Sync/multi-operation-envelope-integration-probe.php'],
            ['php', 'tests/Integration/Infrastructure/Sync/pull-sync-service-probe.php'],
            ['php', 'tests/Integration/Infrastructure/Sync/sync-journal-persistence-probe.php'],
            ['php', 'tests/Integration/Student360/student360-http-e2e-probe.php'],
            ['php', 'tests/Integration/Teacher/teacher-functional-http-probe.php'],
            ['php', 'tests/Integration/Teacher/area-functional-http-probe.php'],
            ['php', 'tests/Integration/Teacher/pedagogical-functional-http-probe.php'],
            ['php', 'tests/Integration/Teacher/improvement-functional-http-probe.php'],
            ['php', 'tests/Integration/Teacher/project-functional-http-probe.php'],
            ['php', 'tests/Integration/Teacher/experience-functional-http-probe.php'],
        ], true);
    }
}
