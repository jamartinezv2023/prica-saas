<?php

declare(strict_types=1);

namespace App\Tests\Support\Database;

use Symfony\Component\Process\Process;

final class CommandRunner implements ProcessExecutor
{
    public function run(array $command, array $environment = []): ProcessResult
    {
        $console = array_slice($command, 0, 2) === [
            PHP_BINARY, 'tests/Support/Database/isolated-console.php',
        ] && AllowedIntegrationCommand::console(array_slice($command, 2));
        $probe = ($command[0] ?? null) === PHP_BINARY
            && AllowedIntegrationCommand::probe(['php', ...array_slice($command, 1)]);
        $schema = $command === ['bash', 'bin/check-schema-sync'];
        if (!$console && !$probe && !$schema) {
            IntegrationDatabaseGuard::rejectUnverifiedDestination();
        }
        $matched = false;
        foreach (IsolatedDatabaseLease::all() as $lease) {
            $expected = (new SymfonyTestEnvironment($lease->connection))->variables();
            $expected['PRICA_QA_LEASE_ID'] = $lease->id;
            $expected['APP_RUNTIME_OPTIONS'] = '{"disable_dotenv":true}';
            if ($schema) {
                $expected['PRICA_QA_PHP'] = PHP_BINARY;
                $expected['PATH'] = dirname(__DIR__, 3) . '/tests/Support/Database/schema-shim:/usr/local/bin:/usr/bin:/bin';
            }
            if ($environment === $expected) {
                $matched = true;
            }
        }
        if (!$matched) {
            IntegrationDatabaseGuard::rejectUnverifiedDestination();
        }
        $process = new Process($command, dirname(__DIR__, 3), $environment, null, 180.0);
        $exitCode = $process->run();

        return new ProcessResult($exitCode, $process->getOutput(), $process->getErrorOutput());
    }
}
