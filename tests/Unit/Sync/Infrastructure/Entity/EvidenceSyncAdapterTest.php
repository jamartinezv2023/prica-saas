<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync\Infrastructure\Entity;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicPeriod;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicYear;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\SubjectArea;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\Evidence;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Sync\Domain\Contract\SyncOperation;
use App\Sync\Domain\ValueObject\SyncEntityType;
use App\Sync\Domain\ValueObject\SyncOperationType;
use App\Sync\Infrastructure\Entity\EvidenceSyncAdapter;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Campus;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Institution;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class EvidenceSyncAdapterTest extends TestCase
{
    public function testReturnsCurrentEvidenceState(): void
    {
        $fixture = $this->createFixture();
        $evidence = $fixture['evidence'];

        $entityManager = $this->createMock(
            EntityManagerInterface::class
        );

        $entityManager
            ->expects(self::once())
            ->method('find')
            ->with(
                Evidence::class,
                $evidence->id()
            )
            ->willReturn($evidence);

        $adapter = new EvidenceSyncAdapter(
            $entityManager
        );

        $operation = $this->operation(
            tenantId: $fixture['tenant']->id(),
            entityId: $evidence->id(),
            baseVersion: 1,
            payload: [
                'title' => 'Título actualizado',
            ]
        );

        $state = $adapter->stateFor($operation);

        self::assertTrue($state->exists());
        self::assertFalse($state->deleted());
        self::assertSame(1, $state->version());
        self::assertTrue(
            $state->tenantId()->equals(
                $fixture['tenant']->id()
            )
        );
        self::assertTrue(
            $state->entityId()->equals(
                $evidence->id()
            )
        );
    }

    public function testReturnsMissingStateWhenEvidenceDoesNotExist(): void
    {
        $tenantId = Uuid::v7();
        $entityId = Uuid::v7();

        $entityManager = $this->createMock(
            EntityManagerInterface::class
        );

        $entityManager
            ->expects(self::once())
            ->method('find')
            ->with(
                Evidence::class,
                $entityId
            )
            ->willReturn(null);

        $adapter = new EvidenceSyncAdapter(
            $entityManager
        );

        $operation = $this->operation(
            tenantId: $tenantId,
            entityId: $entityId,
            baseVersion: 1,
            payload: [
                'title' => 'Título actualizado',
            ]
        );

        $state = $adapter->stateFor($operation);

        self::assertFalse($state->exists());
        self::assertFalse($state->deleted());
        self::assertSame(0, $state->version());
        self::assertTrue(
            $state->tenantId()->equals($tenantId)
        );
        self::assertTrue(
            $state->entityId()->equals($entityId)
        );
    }

    public function testAppliesSingleTitleMutationAndAdvancesVersionOnce(): void
    {
        $fixture = $this->createFixture();
        $evidence = $fixture['evidence'];

        $entityManager = $this->createMock(
            EntityManagerInterface::class
        );

        $entityManager
            ->expects(self::once())
            ->method('find')
            ->with(
                Evidence::class,
                $evidence->id()
            )
            ->willReturn($evidence);

        $adapter = new EvidenceSyncAdapter(
            $entityManager
        );

        $operation = $this->operation(
            tenantId: $fixture['tenant']->id(),
            entityId: $evidence->id(),
            baseVersion: 1,
            payload: [
                'title' => 'Título sincronizado',
            ]
        );

        $state = $adapter->apply($operation);

        self::assertSame(
            'Título sincronizado',
            $evidence->title()
        );
        self::assertSame(2, $evidence->version());
        self::assertSame(2, $state->version());
        self::assertTrue($state->exists());
    }

    public function testAppliesMultiFieldUpdateAsSingleVersionTransition(): void
    {
        $fixture = $this->createFixture();
        $evidence = $fixture['evidence'];

        $entityManager = $this->createMock(
            EntityManagerInterface::class
        );

        $entityManager
            ->expects(self::once())
            ->method('find')
            ->with(
                Evidence::class,
                $evidence->id()
            )
            ->willReturn($evidence);

        $adapter = new EvidenceSyncAdapter(
            $entityManager
        );

        $operation = $this->operation(
            tenantId: $fixture['tenant']->id(),
            entityId: $evidence->id(),
            baseVersion: 1,
            payload: [
                'title' => 'Título sincronizado',
                'description' => 'Descripción sincronizada',
                'evidenceDate' => '2026-08-12',
            ]
        );

        $state = $adapter->apply($operation);

        self::assertSame(
            'Título sincronizado',
            $evidence->title()
        );
        self::assertSame(
            'Descripción sincronizada',
            $evidence->description()
        );
        self::assertSame(
            '2026-08-12',
            $evidence->evidenceDate()->format('Y-m-d')
        );

        self::assertSame(
            2,
            $evidence->version()
        );

        self::assertSame(
            2,
            $state->version()
        );
    }

    public function testRejectsEvidenceBelongingToAnotherTenant(): void
    {
        $fixture = $this->createFixture();
        $evidence = $fixture['evidence'];

        $entityManager = $this->createMock(
            EntityManagerInterface::class
        );

        $entityManager
            ->method('find')
            ->willReturn($evidence);

        $adapter = new EvidenceSyncAdapter(
            $entityManager
        );

        $operation = $this->operation(
            tenantId: Uuid::v7(),
            entityId: $evidence->id(),
            baseVersion: 1,
            payload: [
                'title' => 'No debe aplicarse',
            ]
        );

        $this->expectException(
            \LogicException::class
        );

        $this->expectExceptionMessage(
            'La evidencia pertenece a otro tenant.'
        );

        $adapter->apply($operation);
    }

    public function testRejectsUnknownPayloadField(): void
    {
        $fixture = $this->createFixture();

        $entityManager = $this->createMock(
            EntityManagerInterface::class
        );

        $entityManager
            ->method('find')
            ->willReturn(
                $fixture['evidence']
            );

        $adapter = new EvidenceSyncAdapter(
            $entityManager
        );

        $operation = $this->operation(
            tenantId: $fixture['tenant']->id(),
            entityId: $fixture['evidence']->id(),
            baseVersion: 1,
            payload: [
                'unknownField' => 'value',
            ]
        );

        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->expectExceptionMessage(
            'El payload contiene un campo no soportado.'
        );

        $adapter->apply($operation);
    }

    public function testRejectsInvalidTitlePayload(): void
    {
        $fixture = $this->createFixture();
        $evidence = $fixture['evidence'];

        $entityManager = $this->createMock(
            EntityManagerInterface::class
        );

        $entityManager
            ->method('find')
            ->willReturn($evidence);

        $adapter = new EvidenceSyncAdapter(
            $entityManager
        );

        $operation = $this->operation(
            tenantId: $fixture['tenant']->id(),
            entityId: $evidence->id(),
            baseVersion: 1,
            payload: [
                'title' => 123,
            ]
        );

        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->expectExceptionMessage(
            'El campo title debe ser string.'
        );

        $adapter->apply($operation);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function operation(
        Uuid $tenantId,
        Uuid $entityId,
        int $baseVersion,
        array $payload
    ): SyncOperation {
        return new SyncOperation(
            operationId: Uuid::v7(),
            tenantId: $tenantId,
            deviceId: Uuid::v7(),
            entityType: SyncEntityType::EVIDENCE,
            entityId: $entityId,
            operationType: SyncOperationType::UPDATE,
            baseVersion: $baseVersion,
            payload: $payload,
            occurredAt: new \DateTimeImmutable(
                '2026-08-11T20:00:00-05:00'
            )
        );
    }

    /**
     * @return array{
     *     tenant: Tenant,
     *     evidence: Evidence
     * }
     */
    private function createFixture(): array
    {
        $tenant = $this->createTenant();

        $author = new User(
            $tenant,
            'sync-author@example.test',
            str_repeat('a', 60)
        );

        $institution = new Institution(
            $tenant,
            'Institución Sync'
        );

        $campus = new Campus(
            $tenant,
            $institution,
            'Sede Sync'
        );

        $year = new AcademicYear(
            $tenant,
            2026
        );

        $period = new AcademicPeriod(
            $tenant,
            $year,
            1,
            'Primer periodo',
            new \DateTimeImmutable('2026-01-20'),
            new \DateTimeImmutable('2026-04-10')
        );

        $area = new SubjectArea(
            $tenant,
            'SYNC',
            'Sincronización'
        );

        $evidence = new Evidence(
            $tenant,
            $author,
            $campus,
            $period,
            $area,
            'Título original',
            'Descripción original',
            new \DateTimeImmutable('2026-08-11')
        );

        return [
            'tenant' => $tenant,
            'evidence' => $evidence,
        ];
    }

    private function createTenant(): Tenant
    {
        return new Tenant(
            'tenant-sync-' . Uuid::v7()->toRfc4122(),
            'Tenant Sync'
        );
    }
}
