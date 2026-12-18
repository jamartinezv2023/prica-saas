<?php

declare(strict_types=1);

namespace App\Evidence\Application\Query;

use App\Academic\Domain\ValueObject\EducationStage;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGrade;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGroup;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicPeriod;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Student;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Subject;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\SubjectArea;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\Evidence;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\EvidenceAcademicContext;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Campus;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

final class EvidenceSearch
{
    private const STATUSES = [
        Evidence::STATUS_DRAFT,
        Evidence::STATUS_REGISTERED,
        Evidence::STATUS_IN_REVIEW,
        Evidence::STATUS_VALIDATED,
        Evidence::STATUS_REJECTED,
        Evidence::STATUS_ARCHIVED,
    ];

    private const VISIBILITIES = [
        Evidence::VISIBILITY_PRIVATE,
        Evidence::VISIBILITY_INSTITUTIONAL,
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager
    ) {}

    /**
     * @param array<string, mixed> $query
     * @return array<string, string>
     */
    public function normalizeFilters(array $query): array
    {
        $filters = [
            'q' => $this->text($query['q'] ?? null, 180),
            'campus' => $this->uuid($query['campus'] ?? null),
            'area' => $this->uuid($query['area'] ?? null),
            'period' => $this->uuid($query['period'] ?? null),
            'stage' => $this->choice(
                $query['stage'] ?? null,
                array_map(static fn(EducationStage $stage): string => $stage->value, EducationStage::cases())
            ),
            'grade' => $this->uuid($query['grade'] ?? null),
            'group' => $this->uuid($query['group'] ?? null),
            'student' => $this->uuid($query['student'] ?? null),
            'subject' => $this->uuid($query['subject'] ?? null),
            'status' => $this->choice($query['status'] ?? null, self::STATUSES),
            'visibility' => $this->choice(
                $query['visibility'] ?? null,
                self::VISIBILITIES
            ),
            'from' => $this->date($query['from'] ?? null),
            'to' => $this->date($query['to'] ?? null),
        ];

        if (
            '' !== $filters['from']
            && '' !== $filters['to']
            && $filters['from'] > $filters['to']
        ) {
            [$filters['from'], $filters['to']] = [
                $filters['to'],
                $filters['from'],
            ];
        }

        return $filters;
    }

    /**
     * @param array<string, string> $filters
     * @return list<Evidence>
     */
    public function search(Tenant $tenant, array $filters, ?\App\Identity\Infrastructure\Persistence\Doctrine\Entity\User $viewer = null): array
    {
        return $this->filteredBuilder($tenant, $filters, $viewer)->getQuery()->getResult();
    }

    /** @param array<string, string> $filters */
    private function filteredBuilder(Tenant $tenant, array $filters, ?\App\Identity\Infrastructure\Persistence\Doctrine\Entity\User $viewer): \Doctrine\ORM\QueryBuilder
    {
        $builder = $this->entityManager
            ->getRepository(Evidence::class)
            ->createQueryBuilder('e')
            ->innerJoin('e.campus', 'c')
            ->addSelect('c')
            ->innerJoin('e.area', 'a')
            ->addSelect('a')
            ->innerJoin('e.academicPeriod', 'p')
            ->addSelect('p')
            ->innerJoin('e.author', 'u')
            ->addSelect('u')
            ->leftJoin(
                EvidenceAcademicContext::class,
                'ctx',
                'WITH',
                'IDENTITY(ctx.evidence) = e.id'
            )
            ->leftJoin('ctx.academicGroup', 'g')
            ->leftJoin('g.academicGrade', 'gr')
            ->leftJoin('ctx.subject', 's')
            ->leftJoin('ctx.enrollment', 'enr')
            ->leftJoin('enr.student', 'st')
            ->andWhere('IDENTITY(e.tenant) = :tenantId')
            ->setParameter('tenantId', $tenant->id(), 'uuid')
            ->orderBy('e.evidenceDate', 'DESC')
            ->addOrderBy('e.createdAt', 'DESC')->addOrderBy('e.id', 'ASC');
        if ($viewer !== null) {
            $builder->andWhere('(e.visibility = :institutional OR IDENTITY(e.author) = :viewer)')->setParameter('institutional', Evidence::VISIBILITY_INSTITUTIONAL)->setParameter('viewer', $viewer->id(), 'uuid');
        }

        if ('' !== $filters['q']) {
            $builder
                ->andWhere(
                    'LOWER(e.title) LIKE :term OR LOWER(e.description) LIKE :term'
                )
                ->setParameter(
                    'term',
                    '%' . mb_strtolower($filters['q']) . '%'
                );
        }

        $this->applyUuidFilter($builder, 'c.id', 'campusId', $filters['campus']);
        $this->applyUuidFilter($builder, 'a.id', 'areaId', $filters['area']);
        $this->applyUuidFilter($builder, 'p.id', 'periodId', $filters['period']);
        $this->applyUuidFilter($builder, 'gr.id', 'gradeId', $filters['grade']);
        $this->applyUuidFilter($builder, 'g.id', 'groupId', $filters['group']);
        $this->applyUuidFilter($builder, 'st.id', 'studentId', $filters['student']);
        $this->applyUuidFilter($builder, 's.id', 'subjectId', $filters['subject']);

        if ('' !== $filters['stage']) {
            $builder
                ->andWhere('gr.educationStage = :educationStage')
                ->setParameter('educationStage', $filters['stage']);
        }

        if ('' !== $filters['status']) {
            $builder
                ->andWhere('e.status = :status')
                ->setParameter('status', $filters['status']);
        }

        if ('' !== $filters['visibility']) {
            $builder
                ->andWhere('e.visibility = :visibility')
                ->setParameter('visibility', $filters['visibility']);
        }

        if ('' !== $filters['from']) {
            $builder
                ->andWhere('e.evidenceDate >= :fromDate')
                ->setParameter(
                    'fromDate',
                    new \DateTimeImmutable($filters['from'])
                );
        }

        if ('' !== $filters['to']) {
            $builder
                ->andWhere('e.evidenceDate <= :toDate')
                ->setParameter(
                    'toDate',
                    new \DateTimeImmutable($filters['to'])
                );
        }

        return $builder;
    }

    /**
     * @param array<string, string> $filters
     * @return array{evidences: list<Evidence>, summary: array<string, int|array<string, int>>, page: int, pages: int}
     */
    public function page(Tenant $tenant, array $filters, int $requested, \App\Identity\Infrastructure\Persistence\Doctrine\Entity\User $viewer): array
    {
        $base = $this->filteredBuilder($tenant, $filters, $viewer);
        $summary = ['total' => 0, 'byStatus' => array_fill_keys(self::STATUSES, 0)];
        foreach (['byStatus' => ['e.status',null], 'byCampus' => ['c.name','c.id'], 'byArea' => ['a.name','a.id'], 'byPeriod' => ['p.name','p.id'], 'byAuthor' => ['u.email','u.id'], 'byDate' => ['e.evidenceDate',null], 'byVisibility' => ['e.visibility',null]] as $key => [$field,$identity]) {
            $q = clone $base;
            $q->select($field . ' AS label, COUNT(DISTINCT e.id) AS amount')->resetDQLPart('orderBy')->groupBy($field);
            if ($identity !== null) {
                $q->addSelect($identity . ' AS bucketId')->addGroupBy($identity);
            }
            $rows = $q->getQuery()->getArrayResult();
            foreach ($rows as $row) {
                $label = $row['label'] instanceof \DateTimeInterface ? $row['label']->format('Y-m-d') : (string) $row['label'];
                if ($identity !== null) {
                    $label .= ' [' . (string) $row['bucketId'] . ']';
                }
                $summary[$key][$label] = (int) $row['amount'];
            }
            $summary[$key] ??= [];
            ksort($summary[$key]);
        }
        $summary['total'] = array_sum($summary['byStatus']);
        $pages = max(1, (int) ceil($summary['total'] / 20));
        $page = min($pages, max(1, $requested));
        $items = $base->distinct()->setFirstResult(($page - 1) * 20)->setMaxResults(20)->getQuery()->getResult();
        return ['evidences' => $items,'summary' => $summary,'page' => $page,'pages' => $pages];
    }

    /**
     * @return array{
     *     campuses: list<Campus>,
     *     areas: list<SubjectArea>,
     *     periods: list<AcademicPeriod>,
     *     stages: list<array{value: string, label: string}>,
     *     grades: list<AcademicGrade>,
     *     groups: list<AcademicGroup>,
     *     students: list<Student>,
     *     subjects: list<Subject>,
     *     statuses: list<string>,
     *     visibilities: list<string>
     * }
     */
    public function filterOptions(Tenant $tenant): array
    {
        /** @var list<Campus> $campuses */
        $campuses = $this->entityManager
            ->getRepository(Campus::class)
            ->findBy(['tenant' => $tenant], ['name' => 'ASC']);

        /** @var list<SubjectArea> $areas */
        $areas = $this->entityManager
            ->getRepository(SubjectArea::class)
            ->findBy(['tenant' => $tenant], ['name' => 'ASC']);

        /** @var list<AcademicGrade> $grades */
        $grades = $this->entityManager
            ->getRepository(AcademicGrade::class)
            ->findBy(['tenant' => $tenant, 'active' => true], ['sortOrder' => 'ASC']);

        /** @var list<AcademicGroup> $groups */
        $groups = $this->entityManager
            ->getRepository(AcademicGroup::class)
            ->findBy(['tenant' => $tenant, 'active' => true], ['name' => 'ASC']);

        /** @var list<Student> $students */
        $students = $this->entityManager
            ->getRepository(Student::class)
            ->findBy(['tenant' => $tenant]);

        /** @var list<Subject> $subjects */
        $subjects = $this->entityManager
            ->getRepository(Subject::class)
            ->findBy(['tenant' => $tenant, 'active' => true], ['name' => 'ASC']);

        /** @var list<AcademicPeriod> $periods */
        $periods = $this->entityManager
            ->getRepository(AcademicPeriod::class)
            ->findBy(['tenant' => $tenant], ['startsOn' => 'DESC']);

        return [
            'campuses' => $campuses,
            'areas' => $areas,
            'periods' => $periods,
            'stages' => [
                ['value' => EducationStage::PRESCHOOL->value, 'label' => 'Preescolar'],
                ['value' => EducationStage::BASIC_PRIMARY->value, 'label' => 'Básica primaria'],
                ['value' => EducationStage::BASIC_SECONDARY->value, 'label' => 'Básica secundaria'],
                ['value' => EducationStage::MEDIA->value, 'label' => 'Media'],
            ],
            'grades' => $grades,
            'groups' => $groups,
            'students' => $students,
            'subjects' => $subjects,
            'statuses' => self::STATUSES,
            'visibilities' => self::VISIBILITIES,
        ];
    }

    /**
     * @param list<Evidence> $evidences
     * @return array{total: int, byStatus: array<string, int>}
     */
    public function summary(array $evidences): array
    {
        $byStatus = array_fill_keys(self::STATUSES, 0);

        foreach ($evidences as $evidence) {
            $status = $evidence->status();

            if (array_key_exists($status, $byStatus)) {
                ++$byStatus[$status];
            }
        }

        return [
            'total' => count($evidences),
            'byStatus' => $byStatus,
        ];
    }

    private function applyUuidFilter(
        \Doctrine\ORM\QueryBuilder $builder,
        string $field,
        string $parameter,
        string $value
    ): void {
        if ('' === $value) {
            return;
        }

        $builder
            ->andWhere(sprintf('%s = :%s', $field, $parameter))
            ->setParameter(
                $parameter,
                Uuid::fromString($value),
                'uuid'
            );
    }

    private function text(mixed $value, int $maxLength): string
    {
        $value = trim((string) $value);

        return mb_substr($value, 0, $maxLength);
    }

    /**
     * @param list<string> $allowed
     */
    private function choice(mixed $value, array $allowed): string
    {
        $value = trim((string) $value);

        return in_array($value, $allowed, true) ? $value : '';
    }

    private function uuid(mixed $value): string
    {
        $value = trim((string) $value);

        if ('' === $value) {
            return '';
        }

        try {
            return Uuid::fromString($value)->toRfc4122();
        } catch (\InvalidArgumentException) {
            return '';
        }
    }

    private function date(mixed $value): string
    {
        $value = trim((string) $value);

        if ('' === $value) {
            return '';
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if (
            !$date instanceof \DateTimeImmutable
            || $date->format('Y-m-d') !== $value
        ) {
            return '';
        }

        return $value;
    }
}
