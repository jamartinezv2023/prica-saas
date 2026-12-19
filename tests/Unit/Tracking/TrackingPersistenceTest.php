<?php

declare(strict_types=1);

namespace App\Tests\Unit\Tracking;

use App\Tracking\Application\Command\RegisterTrackingRecord;
use App\Tracking\Application\Command\RegisterTrackingRecordHandler;
use App\Tracking\Application\Query\StudentTrackingHistory;
use App\Tracking\Domain\Model\TrackingRecord;
use App\Tracking\Domain\ValueObject\TrackingCategory;
use App\Tracking\Domain\ValueObject\TrackingRecordStatus;
use App\Tracking\Infrastructure\Persistence\Doctrine\Entity\TrackingRecord as StoredRecord;
use App\Tracking\Infrastructure\Persistence\Doctrine\Mapper\TrackingRecordMapper;
use App\Tracking\Infrastructure\Persistence\Doctrine\Repository\DoctrineTrackingRecordRepository;
use App\Tracking\Infrastructure\Persistence\InMemory\InMemoryTrackingRecordRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class TrackingPersistenceTest extends TestCase
{
    private const TENANT = '018f0000-0000-7000-8000-000000000001';
    private const STUDENT = '018f0000-0000-7000-8000-000000000002';
    private const AUTHOR = '018f0000-0000-7000-8000-000000000003';
    private const GROUP = '018f0000-0000-7000-8000-000000000004';
    private const SUBJECT = '018f0000-0000-7000-8000-000000000005';
    private const EVIDENCE = '018f0000-0000-7000-8000-000000000006';
    private const RECORD = '018f0000-0000-7000-8000-000000000007';

    private function record(
        string $id = self::RECORD,
        string $tenant = self::TENANT,
        string $student = self::STUDENT,
        string $title = 'Seguimiento',
        string $day = '2026-06-15',
        bool $linked = true
    ): TrackingRecord {
        return new TrackingRecord(
            $id,
            $tenant,
            $student,
            self::AUTHOR,
            TrackingCategory::ENVIRONMENTAL_MANAGEMENT,
            $title,
            'Contenido verificable.',
            new \DateTimeImmutable($day),
            new \DateTimeImmutable('2026-07-01'),
            $linked ? self::GROUP : null,
            $linked ? self::SUBJECT : null,
            $linked ? self::EVIDENCE : null
        );
    }

    public function testMappingRoundTripIncludingOptionalRelationshipsAndArchive(): void
    {
        $mapper = new TrackingRecordMapper();
        foreach ([true, false] as $linked) {
            $original = $this->record(linked: $linked);
            $stored = $mapper->toPersistence($original);
            self::assertEquals($original, $mapper->toDomain($stored));
            self::assertSame(TrackingRecordStatus::ACTIVE, $mapper->toDomain($stored)->status());
            $original->archive();
            $mapper->synchronizePersistence($stored, $original);
            self::assertEquals($original, $mapper->toDomain($stored));
        }
    }

    public function testMapperRejectsAnImmutableFieldMutation(): void
    {
        $mapper = new TrackingRecordMapper();
        $stored = $mapper->toPersistence($this->record());
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Immutable tracking field "title"');
        $mapper->synchronizePersistence($stored, $this->record(title: 'Alterado'));
    }

    public function testRegistrationNormalizesContentAndRejectsDuplicateWithinTenant(): void
    {
        $repository = new InMemoryTrackingRecordRepository();
        $register = new RegisterTrackingRecordHandler($repository);
        $command = new RegisterTrackingRecord(
            self::RECORD,
            self::TENANT,
            self::STUDENT,
            self::AUTHOR,
            TrackingCategory::ENVIRONMENTAL_MANAGEMENT,
            '  Seguimiento  ',
            '  Contenido verificable.  ',
            new \DateTimeImmutable('2026-06-15'),
            new \DateTimeImmutable('2026-07-01'),
            self::GROUP,
            self::SUBJECT,
            self::EVIDENCE
        );
        $record = $register($command);
        self::assertEquals($this->record(), $record);
        self::assertSame($record, $repository->findById(self::TENANT, self::RECORD));
        self::assertNull($repository->findById(self::AUTHOR, self::RECORD));
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Tracking record already exists.');
        $register($command);
    }

    public function testHistoryIsTenantAndStudentScopedAndDeterministicallyOrdered(): void
    {
        $repository = new InMemoryTrackingRecordRepository();
        $early = $this->record(id: self::GROUP, day: '2026-06-01');
        $first = $this->record(id: self::SUBJECT);
        $second = $this->record();
        foreach ([$second, $this->record(tenant: self::AUTHOR), $first, $this->record(id: self::EVIDENCE, student: self::AUTHOR), $early] as $record) {
            $repository->save($record);
        }
        $history = new StudentTrackingHistory($repository);
        self::assertSame([$early, $first, $second], $history(self::TENANT, self::STUDENT));
        self::assertSame([], $history(self::TENANT, self::GROUP));
    }

    public function testDoctrineInsertAndReadUseExactTenantAndRecord(): void
    {
        $record = $this->record();
        $mapper = new TrackingRecordMapper();
        $stored = $mapper->toPersistence($record);
        $repo = $this->createMock(EntityRepository::class);
        $repo->expects(self::exactly(3))->method('findOneBy')
            ->willReturnCallback(static function (array $criteria) use ($stored): ?StoredRecord {
                self::assertEquals(Uuid::fromString(self::RECORD), $criteria['id']);
                static $call = 0;
                ++$call;
                self::assertEquals(Uuid::fromString($call === 3 ? self::AUTHOR : self::TENANT), $criteria['tenantId']);

                return $call === 2 ? $stored : null;
            });
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->with(StoredRecord::class)->willReturn($repo);
        $em->expects(self::once())->method('persist')->with(self::callback(static function (StoredRecord $entity) use ($stored): bool {
            self::assertEquals($stored, $entity);

            return true;
        }));
        $em->expects(self::once())->method('flush');
        $repository = new DoctrineTrackingRecordRepository($em, $mapper);
        $repository->save($record);
        self::assertEquals($record, $repository->findById(self::TENANT, self::RECORD));
        self::assertNull($repository->findById(self::AUTHOR, self::RECORD));
    }

    public function testDoctrineUpdatesStatusWithoutCreatingANewRecord(): void
    {
        $mapper = new TrackingRecordMapper();
        $record = $this->record();
        $stored = $mapper->toPersistence($record);
        $record->archive();
        $repo = $this->createMock(EntityRepository::class);
        $repo->expects(self::once())->method('findOneBy')->with([
            'tenantId' => Uuid::fromString(self::TENANT),
            'id' => Uuid::fromString(self::RECORD),
        ])->willReturn($stored);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->with(StoredRecord::class)->willReturn($repo);
        $em->expects(self::never())->method('persist');
        $em->expects(self::once())->method('flush');
        (new DoctrineTrackingRecordRepository($em, $mapper))->save($record);
        self::assertSame(TrackingRecordStatus::ARCHIVED->value, $stored->status());
    }
}
