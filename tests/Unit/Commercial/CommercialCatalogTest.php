<?php

declare(strict_types=1);

namespace App\Tests\Unit\Commercial;

use App\Commercial\Domain\CommercialPlan;
use App\Commercial\Domain\CommercialService;
use PHPUnit\Framework\TestCase;

final class CommercialCatalogTest extends TestCase
{
    public function testCreatesPlanWithService(): void
    {
        $service = new CommercialService('REPORTS', 'Reports');
        $plan = new CommercialPlan('BASIC', 'Basic', 'COP', 120000, 'MONTHLY');
        $plan->addService($service, 100);
        self::assertSame('COP', $plan->currency());
        self::assertSame(120000, $plan->priceMinor());
        self::assertSame(100, $plan->services()['REPORTS']->limit());
    }

    public function testRejectsDuplicateService(): void
    {
        $plan = new CommercialPlan('BASIC', 'Basic', 'COP', 0, 'MONTHLY');
        $plan->addService(new CommercialService('REPORTS', 'Reports'));
        $this->expectException(\DomainException::class);
        $plan->addService(new CommercialService('REPORTS', 'Reports'));
    }

    public function testRejectsNegativePrice(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new CommercialPlan('BASIC', 'Basic', 'COP', -1, 'MONTHLY');
    }

    public function testRejectsInvalidPeriod(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new CommercialPlan('BASIC', 'Basic', 'COP', 0, 'WEEKLY');
    }

    public function testRejectsInvalidLimit(): void
    {
        $plan = new CommercialPlan('BASIC', 'Basic', 'COP', 0, 'MONTHLY');
        $this->expectException(\InvalidArgumentException::class);
        $plan->addService(new CommercialService('REPORTS', 'Reports'), 0);
    }

    public function testRejectsInactiveService(): void
    {
        $plan = new CommercialPlan('BASIC', 'Basic', 'COP', 0, 'MONTHLY');
        $this->expectException(\DomainException::class);
        $plan->addService(new CommercialService('REPORTS', 'Reports', false));
    }
}
