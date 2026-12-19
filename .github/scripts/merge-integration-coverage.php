<?php

declare(strict_types=1);

use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Report\Clover;

require '/app/vendor/autoload.php';

if ($argc !== 3 || $argv[1] !== '/app/var/coverage/integration-raw'
    || $argv[2] !== '/app/var/coverage/integration-raw/merged-clover.xml') {
    throw new RuntimeException('INVALID_INTEGRATION_REPORT_PATH');
}

// Native coverage snapshots are produced exclusively by this isolated CI run.
// Merge executed-line sets rather than summing per-test percentages.
$files = glob($argv[1] . '/*/*.cov');
if ($files === false || count($files) !== 32) {
    throw new RuntimeException('INTEGRATION_COVERAGE_REPORT_COUNT');
}
$merged = null;
foreach ($files as $file) {
    $coverage = require $file;
    if (!$coverage instanceof CodeCoverage) {
        throw new RuntimeException('INVALID_INTEGRATION_COVERAGE_SNAPSHOT');
    }
    if ($merged === null) {
        $merged = $coverage;
    } else {
        $merged->merge($coverage);
    }
}
if (!$merged instanceof CodeCoverage) {
    throw new RuntimeException('INTEGRATION_COVERAGE_MISSING');
}
(new Clover())->process($merged, $argv[2]);
