<?php

declare(strict_types=1);

namespace App\Tests\Support\Database;

interface ProcessExecutor
{
    /**
     * @param non-empty-list<string> $command
     * @param array<string, string> $environment
     */
    public function run(
        array $command,
        array $environment = []
    ): ProcessResult;
}
