<?php

declare(strict_types=1);

namespace App\Tracking\Infrastructure\Persistence\Doctrine\Query;

use App\Tracking\Application\Query\EnvironmentalTrackingCriteria;
use App\Tracking\Application\Query\EnvironmentalTrackingQuery;
use App\Tracking\Application\Query\EnvironmentalTrackingResult;
use App\Tracking\Domain\ValueObject\TrackingCategory;
use App\Tracking\Infrastructure\Persistence\Doctrine\Entity\TrackingRecord;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Uid\Uuid;

final readonly class DoctrineEnvironmentalTrackingQuery implements
    EnvironmentalTrackingQuery
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {}

    public function search(
        EnvironmentalTrackingCriteria $criteria
    ): array {
        $queryBuilder = $this->baseQuery($criteria);

        $entities = $queryBuilder
            ->orderBy('tracking.occurredAt', 'DESC')
            ->addOrderBy('tracking.id', 'DESC')
            ->setFirstResult($criteria->offset)
            ->setMaxResults($criteria->limit)
            ->getQuery()
            ->getResult();

        $results = [];

        foreach ($entities as $entity) {
            if (!$entity instanceof TrackingRecord) {
                throw new \UnexpectedValueException(
                    'Unexpected environmental tracking entity.'
                );
            }

            $results[] = new EnvironmentalTrackingResult(
                id: $entity->id()->toRfc4122(),
                studentId: $entity->studentId()->toRfc4122(),
                authorUserId: $entity->authorUserId()->toRfc4122(),
                title: $entity->title(),
                content: $entity->content(),
                occurredAt: $entity->occurredAt(),
                createdAt: $entity->createdAt(),
                status: $entity->status(),
                academicGroupId: $this->uuidOrNull(
                    $entity->academicGroupId()
                ),
                subjectId: $this->uuidOrNull(
                    $entity->subjectId()
                ),
                evidenceId: $this->uuidOrNull(
                    $entity->evidenceId()
                ),
            );
        }

        return $results;
    }

    public function count(
        EnvironmentalTrackingCriteria $criteria
    ): int {
        $queryBuilder = $this->baseQuery($criteria);

        $value = $queryBuilder
            ->select('COUNT(tracking.id)')
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $value;
    }

    private function baseQuery(
        EnvironmentalTrackingCriteria $criteria
    ): QueryBuilder {
        $queryBuilder = $this->entityManager
            ->createQueryBuilder()
            ->select('tracking')
            ->from(TrackingRecord::class, 'tracking')
            ->where('tracking.tenantId = :tenantId')
            ->andWhere('tracking.category = :category')
            ->setParameter(
                'tenantId',
                Uuid::fromString($criteria->tenantId),
                'uuid'
            )
            ->setParameter(
                'category',
                TrackingCategory::ENVIRONMENTAL_MANAGEMENT->value
            );

        $queryBuilder->andWhere('tracking.status = :activeStatus')->setParameter('activeStatus', 'ACTIVE');
        $clauses = [];
        $index = 0;
        foreach ($criteria->scope as $group => $context) {
            if (empty($context['subjects']) || empty($context['students'])) {
                continue;
            }
            $groupParam = 'scope_group_' . $index++;
            $queryBuilder->setParameter($groupParam, Uuid::fromString($group), 'uuid');
            $parts = ['tracking.academicGroupId = :' . $groupParam];
            foreach (['subjects' => 'subjectId', 'students' => 'studentId'] as $key => $field) {
                $names = [];
                foreach ($context[$key] as $id) {
                    $name = 'scope_value_' . $index++;
                    $queryBuilder->setParameter($name, Uuid::fromString($id), 'uuid');
                    $names[] = ':' . $name;
                }
                $parts[] = 'tracking.' . $field . ' IN (' . implode(', ', $names) . ')';
            }
            $clauses[] = '(' . implode(' AND ', $parts) . ')';
        }
        $queryBuilder->andWhere($clauses ? '(' . implode(' OR ', $clauses) . ')' : '1 = 0');
        $this->optionalUuid($queryBuilder, 'id', $criteria->recordId);

        $this->optionalUuid(
            $queryBuilder,
            'studentId',
            $criteria->studentId
        );

        $this->optionalUuid(
            $queryBuilder,
            'academicGroupId',
            $criteria->academicGroupId
        );

        $this->optionalUuid(
            $queryBuilder,
            'subjectId',
            $criteria->subjectId
        );

        $this->optionalUuid(
            $queryBuilder,
            'evidenceId',
            $criteria->evidenceId
        );

        if (null !== $criteria->from) {
            $queryBuilder
                ->andWhere('tracking.occurredAt >= :environmentalFrom')
                ->setParameter(
                    'environmentalFrom',
                    $criteria->from
                );
        }

        if (null !== $criteria->to) {
            $queryBuilder
                ->andWhere('tracking.occurredAt <= :environmentalTo')
                ->setParameter(
                    'environmentalTo',
                    $criteria->to
                );
        }

        return $queryBuilder;
    }

    private function optionalUuid(
        QueryBuilder $queryBuilder,
        string $field,
        ?string $value
    ): void {
        if (null === $value || '' === trim($value)) {
            return;
        }

        $parameter = 'environmental_' . $field;

        $queryBuilder
            ->andWhere(
                sprintf(
                    'tracking.%s = :%s',
                    $field,
                    $parameter
                )
            )
            ->setParameter(
                $parameter,
                Uuid::fromString($value),
                'uuid'
            );
    }

    private function uuidOrNull(?Uuid $value): ?string
    {
        return null === $value
            ? null
            : $value->toRfc4122();
    }
}
