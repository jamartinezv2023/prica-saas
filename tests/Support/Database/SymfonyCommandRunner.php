<?php

declare(strict_types=1);

namespace App\Tests\Support\Database;

final readonly class SymfonyCommandRunner
{
    public function __construct(
        private CommandRunner $commandRunner,
        private SymfonyTestEnvironment $environment
    ) {}

    /**
     * @param list<string> $arguments
     */
    public function console(
        array $arguments
    ): ProcessResult {
        return $this->commandRunner->run(
            [
                'php',
                'bin/console',
                ...$arguments,
            ],
            $this->environment->variables()
        );
    }

    public function migrate(): ProcessResult
    {
        return $this->console(
            [
                'doctrine:migrations:migrate',
                '--no-interaction',
                '--allow-no-migration',
                '--env=test',
            ]
        );
    }

    public function migrationsStatus(): ProcessResult
    {
        return $this->console(
            [
                'doctrine:migrations:status',
                '--env=test',
            ]
        );
    }

    public function validateMapping(): ProcessResult
    {
        return $this->console(
            [
                'doctrine:schema:validate',
                '--skip-sync',
                '--env=test',
            ]
        );
    }

    public function clearCache(): ProcessResult
    {
        return $this->console(
            [
                'cache:clear',
                '--no-warmup',
                '--env=test',
            ]
        );
    }
}
