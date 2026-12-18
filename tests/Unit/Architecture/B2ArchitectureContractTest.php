<?php

declare(strict_types=1);

namespace App\Tests\Unit\Architecture;

use App\Tracking\Domain\ValueObject\TrackingCategory;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Campus;
use PHPUnit\Framework\TestCase;

final class B2ArchitectureContractTest extends TestCase
{
    public function testEnvironmentalManagementReusesTrackingVocabulary(): void
    {
        self::assertSame(
            'ENVIRONMENTAL_MANAGEMENT',
            TrackingCategory::ENVIRONMENTAL_MANAGEMENT->value
        );
    }

    public function testUnknownTerritorialStateIsExplicit(): void
    {
        self::assertContains(
            Campus::TERRITORIAL_ZONE_UNSPECIFIED,
            Campus::TERRITORIAL_ZONES
        );
    }
}