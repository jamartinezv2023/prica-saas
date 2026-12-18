<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inclusion;

use App\Tracking\Domain\ValueObject\TrackingCategory;
use PHPUnit\Framework\TestCase;

final class InclusionContractTest extends TestCase
{
    public function testPiarCategoryRemainsAvailable(): void
    {
        self::assertSame(
            'INCLUSION_PIAR',
            TrackingCategory::INCLUSION_PIAR->value
        );
    }

    public function testEnvironmentalCategoryRemainsAvailable(): void
    {
        self::assertSame(
            'ENVIRONMENTAL_MANAGEMENT',
            TrackingCategory::ENVIRONMENTAL_MANAGEMENT->value
        );
    }
}
