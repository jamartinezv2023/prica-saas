<?php

declare(strict_types=1);

namespace App\Tests\Unit\Evidence;

use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\Evidence;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class EvidenceTest extends TestCase
{
    public function testCreaEvidenciaConValoresIniciales(): void
    {
        $evidence = $this->createEvidence();

        self::assertSame(
            'Proyecto ambiental escolar',
            $evidence->title()
        );
        self::assertSame(
            'Descripción inicial',
            $evidence->description()
        );
        self::assertSame('REGISTERED', $evidence->status());
        self::assertSame(
            'INSTITUTIONAL',
            $evidence->visibility()
        );
        self::assertSame(1, $evidence->version());
        self::assertNull($evidence->updatedAt());
    }

    public function testPermitePublicarEvidencia(): void
    {
        $evidence = $this->createEvidence();

        $evidence->publish();

        self::assertSame('PUBLISHED', $evidence->status());
        self::assertSame(2, $evidence->version());
        self::assertNotNull($evidence->updatedAt());
    }

    public function testNoPermiteTituloVacio(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Evidence(
            Uuid::v7(),
            Uuid::v7(),
            Uuid::v7(),
            Uuid::v7(),
            Uuid::v7(),
            '   ',
            null,
            new \DateTimeImmutable('2026-08-01')
        );
    }

    public function testPermiteCambiarDescripcion(): void
    {
        $evidence = $this->createEvidence();

        $evidence->changeDescription('Nueva descripción');

        self::assertSame(
            'Nueva descripción',
            $evidence->description()
        );
        self::assertSame(2, $evidence->version());
    }

    private function createEvidence(): Evidence
    {
        return new Evidence(
            Uuid::v7(),
            Uuid::v7(),
            Uuid::v7(),
            Uuid::v7(),
            Uuid::v7(),
            'Proyecto ambiental escolar',
            'Descripción inicial',
            new \DateTimeImmutable('2026-08-01')
        );
    }
}
