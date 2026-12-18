<?php

declare(strict_types=1);

namespace App\Tracking\Application\Query;

interface EnvironmentalTrackingQuery
{
    /**
     * @return list<EnvironmentalTrackingResult>
     */
    public function search(
        EnvironmentalTrackingCriteria $criteria
    ): array;

    public function count(
        EnvironmentalTrackingCriteria $criteria
    ): int;
}
