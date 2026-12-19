<?php

declare(strict_types=1);

namespace App\Tests\Support\Database;

final readonly class GuardedIntegrationProcessExecutor implements ProcessExecutor
{
    public function __construct(
        private ProcessExecutor $delegate,
        private ?MariaDBTestEnvironment $owner = null,
        private ?MariaDBConnection $connection = null,
    ) {}

    public function run(array $command, array $environment = []): ProcessResult
    {
        if ($this->owner === null || $this->connection === null) {
            IntegrationDatabaseGuard::rejectUnverifiedDestination();
        }

        $this->owner->assertAuthorizedFor($this->connection);
        $expected = (new SymfonyTestEnvironment($this->connection))->variables();
        if ($environment !== $expected) {
            IntegrationDatabaseGuard::rejectUnverifiedDestination();
        }
        $expected['PRICA_QA_LEASE_ID'] = $this->owner->leaseId();
        $expected['APP_RUNTIME_OPTIONS'] = '{"disable_dotenv":true}';

        if (array_slice($command, 0, 2) === ['php', 'bin/console']
            && AllowedIntegrationCommand::console(array_slice($command, 2))) {
            return $this->delegate->run([
                PHP_BINARY, 'tests/Support/Database/isolated-console.php', ...array_slice($command, 2),
            ], $expected);
        }
        if (AllowedIntegrationCommand::probe($command) && isset($command[1])) {
            return $this->delegate->run([PHP_BINARY, $command[1]], $expected);
        }
        if ($command === ['bash', 'bin/check-schema-sync']) {
            // The original read-only schema guard calls php bin/console.
            // The shim routes that invocation to the same guarded kernel.
            $expected['PRICA_QA_PHP'] = PHP_BINARY;
            $expected['PATH'] = dirname(__DIR__, 3) . '/tests/Support/Database/schema-shim:/usr/local/bin:/usr/bin:/bin';
            return $this->delegate->run($command, $expected);
        }

        IntegrationDatabaseGuard::rejectUnverifiedDestination();
    }
}
