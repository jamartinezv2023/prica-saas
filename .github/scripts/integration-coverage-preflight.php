<?php

declare(strict_types=1);

use App\Health\Infrastructure\Http\HealthController;
use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Report\Clover;
use SebastianBergmann\CodeCoverage\Report\PHP as PhpReport;

require '/app/vendor/autoload.php';
require __DIR__ . '/integration-coverage-lib.php';

// This verifies the installed API, serialization and actual Xdebug hits
// before any database lease is created. None of its coverage is published.
$path = tempnam(sys_get_temp_dir(), 'prica-cov-');
if ($path === false) {
    throw new RuntimeException('COVERAGE_PREFLIGHT_TEMPFILE');
}
try {
    $coverage = pricaIntegrationCoverage();
    $coverage->start('preflight');
    $response = (new HealthController())();
    $coverage->stop();
    if ($response->getStatusCode() !== 200) {
        throw new RuntimeException('COVERAGE_PREFLIGHT_HEALTH');
    }
    (new PhpReport())->process($coverage, $path);
    $restored = require $path;
    if (!$restored instanceof CodeCoverage) {
        throw new RuntimeException('COVERAGE_PREFLIGHT_SERIALIZATION');
    }
    $coverage->merge($restored);
    $xml = simplexml_load_string((new Clover())->process($coverage));
    if ($xml === false || (int) $xml->project->metrics['coveredstatements'] <= 0
        || !in_array('/app/src/Health/Infrastructure/Http/HealthController.php', $coverage->getData(true)->coveredFiles(), true)) {
        throw new RuntimeException('COVERAGE_PREFLIGHT_NO_HITS');
    }
    echo "NATIVE_COVERAGE_PREFLIGHT=PASS\n";
} finally {
    unlink($path);
}
