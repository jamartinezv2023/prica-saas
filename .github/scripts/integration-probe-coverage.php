<?php

declare(strict_types=1);

use App\Tests\Support\Database\AllowedIntegrationCommand;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Driver\Selector;
use SebastianBergmann\CodeCoverage\Filter;
use SebastianBergmann\CodeCoverage\Report\PHP as PhpReport;

// PHPUnit measures the parent itself. Only explicitly allowed integration
// probes need their own collector. Never measure migration or console setup.
$script = realpath($_SERVER['argv'][0] ?? '');
if ($script === false || !str_starts_with($script, '/app/tests/Integration/') || !str_ends_with($script, '-probe.php')) {
    return;
}

require_once '/app/vendor/autoload.php';

$relative = substr($script, strlen('/app/'));
$directory = getenv('PRICA_COVERAGE_DIR');
$run = getenv('PRICA_COVERAGE_RUN');
if (!AllowedIntegrationCommand::probe(['php', $relative])
    || getenv('APP_ENV') !== 'test'
    || !is_string($run) || !preg_match('/^[a-f0-9]{32}$/D', $run)
    || getenv('PRICA_QA_RUN_ID') !== $run
    || !is_string($directory) || !preg_match('~^/app/var/coverage/integration-raw/[0-9]{2}$~D', $directory)
    || realpath($directory) !== $directory) {
    throw new RuntimeException('INTEGRATION_COVERAGE_CONTEXT_INVALID');
}

$filter = new Filter();
$filter->includeDirectory('/app/src');
$coverage = new CodeCoverage((new Selector())->forLineCoverage($filter), $filter);
$coverage->start($relative);

register_shutdown_function(static function () use ($coverage, $directory, $relative): void {
    $coverage->stop();
    $path = $directory . '/probe-' . hash('sha256', $relative) . '.cov';
    if (file_exists($path)) {
        throw new RuntimeException('DUPLICATE_PROBE_COVERAGE');
    }
    (new PhpReport())->process($coverage, $path);
});
