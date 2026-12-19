<?php

declare(strict_types=1);

namespace App\Tests\Unit\EducationRegistry;

use App\EducationRegistry\Domain\Service\Saber11TopSelector;
use PHPUnit\Framework\TestCase;

final class Saber11TopSelectorTest extends TestCase
{
    /** @return array{etc: string, sector: string, application: string, establishment: string, average: float, evaluated: int} */
    private function candidate(string $id, string $sector = 'OFFICIAL', string $etc = 'PALMIRA', string $application = '2025-2', float $average = 300.0, int $evaluated = 10): array
    {
        return ['etc' => $etc, 'sector' => $sector, 'application' => $application, 'establishment' => $id, 'average' => $average, 'evaluated' => $evaluated];
    }

    public function testPreservesCutoffTies(): void
    {
        $rows = [];
        for ($i = 1; $i <= 12; ++$i) {
            $rows[] = $this->candidate((string) $i, average: $i >= 10 ? 300.0 : 400.0 - $i);
        }
        self::assertCount(12, (new Saber11TopSelector())->select($rows));
    }

    public function testSeparatesTerritorySectorAndApplication(): void
    {
        $rows = [
            $this->candidate('1'),
            $this->candidate('1', sector: 'NON_OFFICIAL'),
            $this->candidate('1', etc: 'CALI'),
            $this->candidate('1', application: '2025-1'),
        ];
        self::assertCount(4, (new Saber11TopSelector())->select($rows, 1));
    }

    public function testMinimumEvaluatedIsConfigurable(): void
    {
        self::assertSame([], (new Saber11TopSelector())->select([$this->candidate('1', evaluated: 4)], minimumEvaluated: 5));
    }

    public function testRejectsDuplicateRowsRatherThanSilentlyCountingTwice(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Saber11TopSelector())->select([$this->candidate('1'), $this->candidate('1')]);
    }

    public function testRejectsUnsupportedSector(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Saber11TopSelector())->select([$this->candidate('1', sector: 'UNKNOWN')]);
    }

    public function testRejectsMissingFields(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Saber11TopSelector())->select([['etc' => 'PALMIRA']]);
    }

    public function testRejectsInvalidAverage(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Saber11TopSelector())->select([$this->candidate('1', average: 501.0)]);
    }

    public function testSelectionIsDeterministic(): void
    {
        $selector = new Saber11TopSelector();
        $rows = [$this->candidate('b'), $this->candidate('a')];
        self::assertSame(['a', 'b'], array_column($selector->select($rows), 'establishment'));
    }
}
