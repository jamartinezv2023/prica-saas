<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;

final class R19_R2_D_ArchitectureRegressionTest extends TestCase
{
    public function testExistingArchitectureGuardRejectsNewCrossModuleImports(): void
    {
        $root = dirname(__DIR__, 2);
        $guard = $root . '/Dev/PRICA_R19_R2_C_ArchitectureGuard.php';

        self::assertFileExists($guard);
        self::assertSame(
            '4B929E8D0CE78338408674FE28D4AF9D4C3474D0E5F082978407F13044064AA1',
            strtoupper((string) hash_file('sha256', $guard)),
            'Architecture guard changed: review and rebaseline explicitly.'
        );

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = proc_open([PHP_BINARY, $guard, $root], $descriptors, $pipes, $root);
        self::assertIsResource($process, 'Could not launch architecture guard.');

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        self::assertSame(0, $exitCode, (string) $stderr . "\n" . (string) $stdout);
        self::assertStringContainsString('BASELINE_ALLOWED_COUNT=11', (string) $stdout);
        self::assertStringContainsString('CURRENT_CROSS_MODULE_APPLICATION_INFRASTRUCTURE_IMPORTS=11', (string) $stdout);
        self::assertStringContainsString('NEW_FORBIDDEN_IMPORT_COUNT=0', (string) $stdout);
        self::assertStringContainsString('STATUS=PASS', (string) $stdout);
    }
}
