<?php

declare(strict_types=1);

namespace App\Tests\Unit\Tenant;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Campus;
use PHPUnit\Framework\TestCase;

final class CampusTerritorialZoneContractTest extends TestCase
{
    public function testTerritorialVocabularyIsStable(): void
    {
        self::assertSame('URBAN', Campus::TERRITORIAL_ZONE_URBAN);
        self::assertSame('RURAL', Campus::TERRITORIAL_ZONE_RURAL);
        self::assertSame('UNSPECIFIED', Campus::TERRITORIAL_ZONE_UNSPECIFIED);
        self::assertSame(
            ['URBAN', 'RURAL', 'UNSPECIFIED'],
            Campus::TERRITORIAL_ZONES
        );
    }
}