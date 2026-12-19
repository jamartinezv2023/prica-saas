<?php

declare(strict_types=1);

use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Driver\Selector;
use SebastianBergmann\CodeCoverage\Filter;
use SebastianBergmann\FileIterator\Facade;

function pricaIntegrationCoverage(): CodeCoverage
{
    $filter = new Filter();
    $filter->includeFiles((new Facade())->getFilesAsArray('/app/src', '.php'));
    if ($filter->isEmpty()) {
        throw new RuntimeException('INTEGRATION_COVERAGE_SOURCE_MISSING');
    }

    return new CodeCoverage((new Selector())->forLineCoverage($filter), $filter);
}
