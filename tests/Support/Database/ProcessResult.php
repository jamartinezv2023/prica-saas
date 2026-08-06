<?php

declare(strict_types=1);

namespace App\Tests\Support\Database;

final readonly class ProcessResult
{
    public function __construct(
        private int $exitCode,
        private string $standardOutput,
        private string $standardError
    ) {}

    public function exitCode(): int
    {
        return $this->exitCode;
    }

    public function standardOutput(): string
    {
        return $this->standardOutput;
    }

    public function standardError(): string
    {
        return $this->standardError;
    }

    public function combinedOutput(): string
    {
        return trim(
            implode(
                PHP_EOL,
                array_filter(
                    [
                        $this->standardOutput,
                        $this->standardError,
                    ],
                    static fn(string $output): bool => '' !== trim($output)
                )
            )
        );
    }

    public function succeeded(): bool
    {
        return 0 === $this->exitCode;
    }
}
