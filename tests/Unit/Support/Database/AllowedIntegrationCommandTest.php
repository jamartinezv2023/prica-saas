<?php

declare(strict_types=1);

namespace App\Tests\Unit\Support\Database;

use App\Tests\Support\Database\AllowedIntegrationCommand;
use PHPUnit\Framework\TestCase;

final class AllowedIntegrationCommandTest extends TestCase
{
    public function testOnlyExactConsoleCommandsAreAllowed(): void
    {
        self::assertTrue(AllowedIntegrationCommand::console(
            ['doctrine:migrations:migrate', '--no-interaction', '--allow-no-migration', '--env=test']
        ));
        self::assertTrue(AllowedIntegrationCommand::console(
            ['doctrine:schema:update', '--dump-sql', '--no-interaction']
        ));
        self::assertFalse(AllowedIntegrationCommand::console(['doctrine:schema:update', '--force']));
        self::assertFalse(AllowedIntegrationCommand::console(['doctrine:database:drop', '--force']));
        self::assertFalse(AllowedIntegrationCommand::console(
            ['doctrine:migrations:migrate', '--no-interaction', '--allow-no-migration', '--env=prod']
        ));
        self::assertFalse(AllowedIntegrationCommand::console(['-r', 'echo 1;']));
    }

    public function testOnlyExactProjectProbesAreAllowed(): void
    {
        self::assertTrue(AllowedIntegrationCommand::probe(
            ['php', 'tests/Integration/Student360/student360-http-e2e-probe.php']
        ));
        self::assertTrue(AllowedIntegrationCommand::probe(
            ['php', 'tests/Integration/Teacher/teacher-functional-http-probe.php']
        ));
        self::assertFalse(AllowedIntegrationCommand::probe(
            ['php', 'tests/Integration/Teacher/teacher-functional-http-probe.php', '--extra']
        ));
        self::assertTrue(AllowedIntegrationCommand::probe(
            ['php', 'tests/Integration/Teacher/area-functional-http-probe.php']
        ));
        self::assertFalse(AllowedIntegrationCommand::probe(
            ['php', 'tests/Integration/Teacher/area-functional-http-probe.php', '--extra']
        ));
        self::assertTrue(AllowedIntegrationCommand::probe(
            ['php', 'tests/Integration/Teacher/pedagogical-functional-http-probe.php']
        ));
        self::assertFalse(AllowedIntegrationCommand::probe(
            ['php', 'tests/Integration/Teacher/pedagogical-functional-http-probe.php', '--extra']
        ));
        self::assertTrue(AllowedIntegrationCommand::probe(
            ['php', 'tests/Integration/Teacher/improvement-functional-http-probe.php']
        ));
        self::assertFalse(AllowedIntegrationCommand::probe(
            ['php', 'tests/Integration/Teacher/improvement-functional-http-probe.php', '--extra']
        ));
        self::assertTrue(AllowedIntegrationCommand::probe(
            ['php', 'tests/Integration/Teacher/project-functional-http-probe.php']
        ));
        self::assertFalse(AllowedIntegrationCommand::probe(
            ['php', 'tests/Integration/Teacher/project-functional-http-probe.php', '--extra']
        ));
        self::assertTrue(AllowedIntegrationCommand::probe(
            ['php', 'tests/Integration/Teacher/experience-functional-http-probe.php']
        ));
        self::assertFalse(AllowedIntegrationCommand::probe(
            ['php', 'tests/Integration/Teacher/experience-functional-http-probe.php', '--extra']
        ));
        self::assertFalse(AllowedIntegrationCommand::probe(['php', 'bin/console']));
        self::assertFalse(AllowedIntegrationCommand::probe(
            ['php', 'tests/Integration/Student360/student360-http-e2e-probe.php', '--extra']
        ));
        self::assertFalse(AllowedIntegrationCommand::probe(['php', '/tmp/probe.php']));
    }
}
