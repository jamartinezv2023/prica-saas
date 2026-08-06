<?php

declare(strict_types=1);

namespace App\Tests\Support\Database;

final class CommandRunner
{
    /**
     * @param non-empty-list<string> $command
     * @param array<string, string>  $environment
     */
    public function run(
        array $command,
        array $environment = []
    ): ProcessResult {
        $descriptorSpecification = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $pipes = [];

        $baseEnvironment = getenv();

        if (!is_array($baseEnvironment)) {
            $baseEnvironment = [];
        }

        $process = proc_open(
            $command,
            $descriptorSpecification,
            $pipes,
            dirname(__DIR__, 3),
            array_merge(
                $baseEnvironment,
                $environment
            )
        );

        if (!is_resource($process)) {
            throw new \RuntimeException(
                'No fue posible iniciar el proceso solicitado.'
            );
        }

        if (
            !isset($pipes[0], $pipes[1], $pipes[2])
            || !is_resource($pipes[0])
            || !is_resource($pipes[1])
            || !is_resource($pipes[2])
        ) {
            proc_terminate($process);

            throw new \RuntimeException(
                'No fue posible abrir los canales del proceso.'
            );
        }

        fclose($pipes[0]);

        $standardOutput = stream_get_contents($pipes[1]);
        $standardError = stream_get_contents($pipes[2]);

        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);

        return new ProcessResult(
            $exitCode,
            false === $standardOutput
                ? ''
                : $standardOutput,
            false === $standardError
                ? ''
                : $standardError
        );
    }
}
