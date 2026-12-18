<?php

declare(strict_types=1);

namespace App\Tracking\Infrastructure\Persistence\Doctrine\Repository;

use App\Tracking\Domain\Model\TrackingRecord as DomainTrackingRecord;
use App\Tracking\Domain\Port\TrackingRecordRepository;
use App\Tracking\Infrastructure\Persistence\Doctrine\Entity\TrackingRecord as DoctrineTrackingRecord;
use App\Tracking\Infrastructure\Persistence\Doctrine\Mapper\TrackingRecordMapper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

final readonly class DoctrineTrackingRecordRepository implements TrackingRecordRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TrackingRecordMapper $mapper,
    ) {
    }

    public function save(
        DomainTrackingRecord $record
    ): void {
        $repository = $this->entityManager
            ->getRepository(
                DoctrineTrackingRecord::class
            );

        $entity = $repository->findOneBy([
            'tenantId' => Uuid::fromString(
                $record->tenantId()
            ),
            'id' => Uuid::fromString(
                $record->id()
            ),
        ]);

        if ($entity instanceof DoctrineTrackingRecord) {
            $this->mapper->synchronizePersistence(
                $entity,
                $record
            );
        } else {
            $entity = $this->mapper->toPersistence(
                $record
            );

            $this->entityManager->persist(
                $entity
            );
        }

        $this->entityManager->flush();
    }

    public function findById(
        string $tenantId,
        string $id
    ): ?DomainTrackingRecord {
        $entity = $this->entityManager
            ->getRepository(
                DoctrineTrackingRecord::class
            )
            ->findOneBy([
                'tenantId' => Uuid::fromString(
                    $tenantId
                ),
                'id' => Uuid::fromString(
                    $id
                ),
            ]);

        if (!$entity instanceof DoctrineTrackingRecord) {
            return null;
        }

        return $this->mapper->toDomain(
            $entity
        );
    }

    public function findStudentHistory(
        string $tenantId,
        string $studentId
    ): array {
        $entities = $this->entityManager
            ->createQueryBuilder()
            ->select('tracking')
            ->from(
                DoctrineTrackingRecord::class,
                'tracking'
            )
            ->where(
                'tracking.tenantId = :tenantId'
            )
            ->andWhere(
                'tracking.studentId = :studentId'
            )
            ->setParameter(
                'tenantId',
                Uuid::fromString($tenantId),
                'uuid'
            )
            ->setParameter(
                'studentId',
                Uuid::fromString($studentId),
                'uuid'
            )
            ->orderBy(
                'tracking.occurredAt',
                'ASC'
            )
            ->addOrderBy(
                'tracking.id',
                'ASC'
            )
            ->getQuery()
            ->getResult();

        $history = [];

        foreach ($entities as $entity) {
            if (!$entity instanceof DoctrineTrackingRecord) {
                throw new \UnexpectedValueException(
                    'Unexpected Tracking persistence entity.'
                );
            }

            $history[] = $this->mapper->toDomain(
                $entity
            );
        }

        return $history;
    }
}
