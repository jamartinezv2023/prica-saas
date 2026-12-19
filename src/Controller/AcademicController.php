<?php

declare(strict_types=1);

namespace App\Controller;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGroup;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicPeriod;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicYear;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\Evidence;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class AcademicController extends AbstractController
{
    #[Route(
        '/academic',
        name: 'app_academic',
        methods: ['GET']
    )]
    public function index(
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        $user = $this->authenticatedUser();
        $tenant = $user->tenant();

        $years = $entityManager
            ->getRepository(AcademicYear::class)
            ->findBy(
                ['tenant' => $tenant],
                ['year' => 'DESC']
            );

        $currentCalendarYear = (int) (
            new \DateTimeImmutable(
                'now',
                new \DateTimeZone('America/Bogota')
            )
        )->format('Y');

        $requestedYear = trim(
            (string) $request->query->get('year', '')
        );

        $selectedYear = null;

        if ('' !== $requestedYear && ctype_digit($requestedYear)) {
            $selectedYear = $entityManager
                ->getRepository(AcademicYear::class)
                ->findOneBy([
                    'tenant' => $tenant,
                    'year' => (int) $requestedYear,
                ]);
        }

        if (!$selectedYear instanceof AcademicYear) {
            $selectedYear = $entityManager
                ->getRepository(AcademicYear::class)
                ->findOneBy([
                    'tenant' => $tenant,
                    'year' => $currentCalendarYear,
                ]);
        }

        if (!$selectedYear instanceof AcademicYear) {
            $selectedYear = $entityManager
                ->getRepository(AcademicYear::class)
                ->findOneBy([
                    'tenant' => $tenant,
                    'status' => AcademicYear::STATUS_ACTIVE,
                ]);
        }

        if (
            !$selectedYear instanceof AcademicYear
            && [] !== $years
        ) {
            $selectedYear = $years[0];
        }

        $periods = [];

        if ($selectedYear instanceof AcademicYear) {
            $periods = $entityManager
                ->getRepository(AcademicPeriod::class)
                ->findBy(
                    [
                        'tenant' => $tenant,
                        'academicYear' => $selectedYear,
                    ],
                    ['number' => 'ASC']
                );
        }

        $maxYear = $currentCalendarYear;

        foreach ($years as $year) {
            $maxYear = max($maxYear, $year->year());
        }

        $suggestedYear = [] === $years
            ? $currentCalendarYear
            : $maxYear + 1;

        return $this->render(
            'academic/index.html.twig',
            [
                'years' => $years,
                'selectedYear' => $selectedYear,
                'periods' => $periods,
                'currentCalendarYear' => $currentCalendarYear,
                'suggestedYear' => $suggestedYear,
                'yearStatuses' => $this->yearStatuses(),
                'periodStatuses' => $this->periodStatuses(),
            ]
        );
    }

    #[Route(
        '/academic/year',
        name: 'app_academic_year_create',
        methods: ['POST']
    )]
    public function createYear(
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        $user = $this->authenticatedUser();
        $tenant = $user->tenant();

        if (!$this->isCsrfTokenValid(
            'academic_year_create',
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException(
                'Token CSRF inválido.'
            );
        }

        $yearValue = trim(
            (string) $request->request->get('year')
        );

        if (
            '' === $yearValue
            || !ctype_digit($yearValue)
        ) {
            $this->addFlash(
                'error',
                'El año lectivo debe ser un número válido.'
            );

            return $this->redirectToRoute('app_academic');
        }

        $year = (int) $yearValue;

        try {
            $startsOn = $this->nullableDate(
                $request->request->get('starts_on')
            );

            $endsOn = $this->nullableDate(
                $request->request->get('ends_on')
            );

            $status = $this->normalizeStatus(
                $request->request->get('status'),
                $this->yearStatuses()
            );

            if (AcademicYear::STATUS_ACTIVE === $status) {
                $this->assertNoOtherActiveYear(
                    $entityManager,
                    $tenant,
                    null
                );
            }

            $academicYear = new AcademicYear(
                $tenant,
                $year,
                $startsOn,
                $endsOn
            );

            $this->applyYearStatus(
                $academicYear,
                $status
            );

            $entityManager->persist($academicYear);
            $entityManager->flush();
        } catch (
            \InvalidArgumentException |
            \LogicException $exception
        ) {
            $this->addFlash(
                'error',
                $exception->getMessage()
            );

            return $this->redirectToRoute(
                'app_academic',
                ['year' => $year]
            );
        } catch (UniqueConstraintViolationException) {
            $this->addFlash(
                'error',
                'Ese año lectivo ya existe.'
            );

            return $this->redirectToRoute(
                'app_academic',
                ['year' => $year]
            );
        }

        $this->addFlash(
            'success',
            'El año lectivo fue creado correctamente.'
        );

        return $this->redirectToRoute(
            'app_academic',
            ['year' => $year]
        );
    }

    #[Route(
        '/academic/year/{year}',
        name: 'app_academic_year_update',
        requirements: ['year' => '\d{4}'],
        methods: ['POST']
    )]
    public function updateYear(
        int $year,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        $user = $this->authenticatedUser();
        $tenant = $user->tenant();

        $academicYear = $this->ownedYear(
            $entityManager,
            $tenant,
            $year
        );

        if (!$this->isCsrfTokenValid(
            'academic_year_update_' . $year,
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException(
                'Token CSRF inválido.'
            );
        }

        try {
            $startsOn = $this->nullableDate(
                $request->request->get('starts_on')
            );

            $endsOn = $this->nullableDate(
                $request->request->get('ends_on')
            );

            $status = $this->normalizeStatus(
                $request->request->get('status'),
                $this->yearStatuses()
            );

            $periods = $entityManager
                ->getRepository(AcademicPeriod::class)
                ->findBy([
                    'tenant' => $tenant,
                    'academicYear' => $academicYear,
                ]);

            $this->assertPeriodsFitYear(
                $periods,
                $startsOn,
                $endsOn
            );

            if (AcademicYear::STATUS_ACTIVE === $status) {
                $this->assertNoOtherActiveYear(
                    $entityManager,
                    $tenant,
                    $academicYear
                );
            }

            if (AcademicYear::STATUS_CLOSED === $status) {
                foreach ($periods as $period) {
                    if ($period->isActive()) {
                        throw new \LogicException(
                            'No puede cerrar el año mientras tenga un período activo.'
                        );
                    }
                }
            }

            $academicYear->changeDates(
                $startsOn,
                $endsOn
            );

            $this->applyYearStatus(
                $academicYear,
                $status
            );

            $entityManager->flush();
        } catch (
            \InvalidArgumentException |
            \LogicException $exception
        ) {
            $this->addFlash(
                'error',
                $exception->getMessage()
            );

            return $this->redirectToRoute(
                'app_academic',
                ['year' => $year]
            );
        }

        $this->addFlash(
            'success',
            'El año lectivo fue actualizado.'
        );

        return $this->redirectToRoute(
            'app_academic',
            ['year' => $year]
        );
    }

    #[Route(
        '/academic/year/{year}/delete',
        name: 'app_academic_year_delete',
        requirements: ['year' => '\d{4}'],
        methods: ['POST']
    )]
    public function deleteYear(
        int $year,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        $user = $this->authenticatedUser();
        $tenant = $user->tenant();

        $academicYear = $this->ownedYear(
            $entityManager,
            $tenant,
            $year
        );

        if (!$this->isCsrfTokenValid(
            'academic_year_delete_' . $year,
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException(
                'Token CSRF inválido.'
            );
        }

        $periodCount = $entityManager
            ->getRepository(AcademicPeriod::class)
            ->count([
                'tenant' => $tenant,
                'academicYear' => $academicYear,
            ]);

        $groupCount = $entityManager
            ->getRepository(AcademicGroup::class)
            ->count([
                'tenant' => $tenant,
                'academicYear' => $academicYear,
            ]);

        if ($periodCount > 0 || $groupCount > 0) {
            $this->addFlash(
                'error',
                'No se puede eliminar un año con períodos o grupos asociados.'
            );

            return $this->redirectToRoute(
                'app_academic',
                ['year' => $year]
            );
        }

        $entityManager->remove($academicYear);
        $entityManager->flush();

        $this->addFlash(
            'success',
            'El año lectivo fue eliminado.'
        );

        return $this->redirectToRoute('app_academic');
    }

    #[Route(
        '/academic/period',
        name: 'app_academic_period_create',
        methods: ['POST']
    )]
    public function createPeriod(
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        $user = $this->authenticatedUser();
        $tenant = $user->tenant();

        if (!$this->isCsrfTokenValid(
            'academic_period_create',
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException(
                'Token CSRF inválido.'
            );
        }

        $yearValue = trim(
            (string) $request->request->get('academic_year')
        );

        $numberValue = trim(
            (string) $request->request->get('number')
        );

        $name = trim(
            (string) $request->request->get('name')
        );

        if (
            !ctype_digit($yearValue)
            || !ctype_digit($numberValue)
        ) {
            $this->addFlash(
                'error',
                'El año y el número de período son obligatorios.'
            );

            return $this->redirectToRoute('app_academic');
        }

        $year = (int) $yearValue;

        $academicYear = $this->ownedYear(
            $entityManager,
            $tenant,
            $year
        );

        try {
            $startsOn = $this->requiredDate(
                $request->request->get('starts_on')
            );

            $endsOn = $this->requiredDate(
                $request->request->get('ends_on')
            );

            $status = $this->normalizeStatus(
                $request->request->get('status'),
                $this->periodStatuses()
            );

            $this->assertPeriodFitsYear(
                $academicYear,
                $startsOn,
                $endsOn
            );

            $this->assertNoPeriodOverlap(
                $entityManager,
                $tenant,
                $academicYear,
                $startsOn,
                $endsOn,
                null
            );

            if (AcademicPeriod::STATUS_ACTIVE === $status) {
                if (!$academicYear->isActive()) {
                    throw new \LogicException(
                        'Solo puede activar un período perteneciente al año lectivo activo.'
                    );
                }

                $this->assertNoOtherActivePeriod(
                    $entityManager,
                    $tenant,
                    null
                );
            }

            $period = new AcademicPeriod(
                $tenant,
                $academicYear,
                (int) $numberValue,
                $name,
                $startsOn,
                $endsOn
            );

            $this->applyPeriodStatus(
                $period,
                $status
            );

            $entityManager->persist($period);
            $entityManager->flush();
        } catch (
            \InvalidArgumentException |
            \LogicException $exception
        ) {
            $this->addFlash(
                'error',
                $exception->getMessage()
            );

            return $this->redirectToRoute(
                'app_academic',
                ['year' => $year]
            );
        } catch (UniqueConstraintViolationException) {
            $this->addFlash(
                'error',
                'Ese número de período ya existe en el año seleccionado.'
            );

            return $this->redirectToRoute(
                'app_academic',
                ['year' => $year]
            );
        }

        $this->addFlash(
            'success',
            'El período académico fue creado.'
        );

        return $this->redirectToRoute(
            'app_academic',
            ['year' => $year]
        );
    }

    #[Route(
        '/academic/year/{year}/period/{number}',
        name: 'app_academic_period_update',
        requirements: [
            'year' => '\d{4}',
            'number' => '\d{1,3}',
        ],
        methods: ['POST']
    )]
    public function updatePeriod(
        int $year,
        int $number,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        $user = $this->authenticatedUser();
        $tenant = $user->tenant();

        $academicYear = $this->ownedYear(
            $entityManager,
            $tenant,
            $year
        );

        $period = $this->ownedPeriod(
            $entityManager,
            $tenant,
            $academicYear,
            $number
        );

        if (!$this->isCsrfTokenValid(
            'academic_period_update_' . $year . '_' . $number,
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException(
                'Token CSRF inválido.'
            );
        }

        try {
            $name = trim(
                (string) $request->request->get('name')
            );

            $startsOn = $this->requiredDate(
                $request->request->get('starts_on')
            );

            $endsOn = $this->requiredDate(
                $request->request->get('ends_on')
            );

            $status = $this->normalizeStatus(
                $request->request->get('status'),
                $this->periodStatuses()
            );

            $this->assertPeriodFitsYear(
                $academicYear,
                $startsOn,
                $endsOn
            );

            $this->assertNoPeriodOverlap(
                $entityManager,
                $tenant,
                $academicYear,
                $startsOn,
                $endsOn,
                $period
            );

            if (AcademicPeriod::STATUS_ACTIVE === $status) {
                if (!$academicYear->isActive()) {
                    throw new \LogicException(
                        'Solo puede activar un período perteneciente al año lectivo activo.'
                    );
                }

                $this->assertNoOtherActivePeriod(
                    $entityManager,
                    $tenant,
                    $period
                );
            }

            $period->rename($name);
            $period->changeDates(
                $startsOn,
                $endsOn
            );

            $this->applyPeriodStatus(
                $period,
                $status
            );

            $entityManager->flush();
        } catch (
            \InvalidArgumentException |
            \LogicException $exception
        ) {
            $this->addFlash(
                'error',
                $exception->getMessage()
            );
        }

        return $this->redirectToRoute(
            'app_academic',
            ['year' => $year]
        );
    }

    #[Route(
        '/academic/period/{number}/edit',
        name: 'app_academic_period_edit',
        requirements: ['number' => '\d{1,3}'],
        methods: ['POST']
    )]
    public function legacyUpdatePeriod(
        int $number,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        $yearValue = trim(
            (string) $request->request->get('academic_year')
        );

        if (!ctype_digit($yearValue)) {
            $this->addFlash(
                'error',
                'Seleccione explícitamente el año lectivo.'
            );

            return $this->redirectToRoute('app_academic');
        }

        return $this->updatePeriod(
            (int) $yearValue,
            $number,
            $request,
            $entityManager
        );
    }

    #[Route(
        '/academic/year/{year}/period/{number}/delete',
        name: 'app_academic_period_delete',
        requirements: [
            'year' => '\d{4}',
            'number' => '\d{1,3}',
        ],
        methods: ['POST']
    )]
    public function deletePeriod(
        int $year,
        int $number,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        $user = $this->authenticatedUser();
        $tenant = $user->tenant();

        $academicYear = $this->ownedYear(
            $entityManager,
            $tenant,
            $year
        );

        $period = $this->ownedPeriod(
            $entityManager,
            $tenant,
            $academicYear,
            $number
        );

        if (!$this->isCsrfTokenValid(
            'academic_period_delete_' . $year . '_' . $number,
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException(
                'Token CSRF inválido.'
            );
        }

        $evidenceCount = $entityManager
            ->getRepository(Evidence::class)
            ->count([
                'tenant' => $tenant,
                'academicPeriod' => $period,
            ]);

        if ($evidenceCount > 0) {
            $this->addFlash(
                'error',
                'No se puede eliminar un período con evidencias asociadas.'
            );

            return $this->redirectToRoute(
                'app_academic',
                ['year' => $year]
            );
        }

        $entityManager->remove($period);
        $entityManager->flush();

        $this->addFlash(
            'success',
            'El período académico fue eliminado.'
        );

        return $this->redirectToRoute(
            'app_academic',
            ['year' => $year]
        );
    }

    private function authenticatedUser(): User
    {
        $this->denyAccessUnlessGranted(
            'IS_AUTHENTICATED_FULLY'
        );

        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException(
                'Usuario institucional autenticado inválido.'
            );
        }

        return $user;
    }

    private function ownedYear(
        EntityManagerInterface $entityManager,
        object $tenant,
        int $year
    ): AcademicYear {
        $academicYear = $entityManager
            ->getRepository(AcademicYear::class)
            ->findOneBy([
                'tenant' => $tenant,
                'year' => $year,
            ]);

        if (!$academicYear instanceof AcademicYear) {
            throw $this->createNotFoundException(
                'El año lectivo solicitado no existe.'
            );
        }

        return $academicYear;
    }

    private function ownedPeriod(
        EntityManagerInterface $entityManager,
        object $tenant,
        AcademicYear $academicYear,
        int $number
    ): AcademicPeriod {
        $period = $entityManager
            ->getRepository(AcademicPeriod::class)
            ->findOneBy([
                'tenant' => $tenant,
                'academicYear' => $academicYear,
                'number' => $number,
            ]);

        if (!$period instanceof AcademicPeriod) {
            throw $this->createNotFoundException(
                'El período académico solicitado no existe.'
            );
        }

        return $period;
    }

    /**
     * @return list<string>
     */
    private function yearStatuses(): array
    {
        return [
            AcademicYear::STATUS_PLANNED,
            AcademicYear::STATUS_ACTIVE,
            AcademicYear::STATUS_CLOSED,
        ];
    }

    /**
     * @return list<string>
     */
    private function periodStatuses(): array
    {
        return [
            AcademicPeriod::STATUS_PLANNED,
            AcademicPeriod::STATUS_ACTIVE,
            AcademicPeriod::STATUS_CLOSED,
        ];
    }

    /**
     * @param list<string> $allowed
     */
    private function normalizeStatus(
        mixed $value,
        array $allowed
    ): string {
        $status = mb_strtoupper(
            trim((string) $value)
        );

        if (!in_array($status, $allowed, true)) {
            throw new \InvalidArgumentException(
                'El estado seleccionado no es válido.'
            );
        }

        return $status;
    }

    private function applyYearStatus(
        AcademicYear $academicYear,
        string $status
    ): void {
        match ($status) {
            AcademicYear::STATUS_PLANNED => $academicYear->plan(),
            AcademicYear::STATUS_ACTIVE => $academicYear->activate(),
            AcademicYear::STATUS_CLOSED => $academicYear->close(),
            default => throw new \InvalidArgumentException(
                'Estado de año lectivo inválido.'
            ),
        };
    }

    private function applyPeriodStatus(
        AcademicPeriod $period,
        string $status
    ): void {
        match ($status) {
            AcademicPeriod::STATUS_PLANNED => $period->plan(),
            AcademicPeriod::STATUS_ACTIVE => $period->activate(),
            AcademicPeriod::STATUS_CLOSED => $period->close(),
            default => throw new \InvalidArgumentException(
                'Estado de período inválido.'
            ),
        };
    }

    private function assertNoOtherActiveYear(
        EntityManagerInterface $entityManager,
        object $tenant,
        ?AcademicYear $current
    ): void {
        $activeYears = $entityManager
            ->getRepository(AcademicYear::class)
            ->findBy([
                'tenant' => $tenant,
                'status' => AcademicYear::STATUS_ACTIVE,
            ]);

        foreach ($activeYears as $activeYear) {
            if (
                null === $current
                || !$activeYear->id()->equals(
                    $current->id()
                )
            ) {
                throw new \LogicException(
                    'Ya existe otro año lectivo activo.'
                );
            }
        }
    }

    private function assertNoOtherActivePeriod(
        EntityManagerInterface $entityManager,
        object $tenant,
        ?AcademicPeriod $current
    ): void {
        $activePeriods = $entityManager
            ->getRepository(AcademicPeriod::class)
            ->findBy([
                'tenant' => $tenant,
                'status' => AcademicPeriod::STATUS_ACTIVE,
            ]);

        foreach ($activePeriods as $activePeriod) {
            if (
                null === $current
                || !$activePeriod->id()->equals(
                    $current->id()
                )
            ) {
                throw new \LogicException(
                    'Ya existe otro período académico activo.'
                );
            }
        }
    }

    /**
     * @param list<AcademicPeriod> $periods
     */
    private function assertPeriodsFitYear(
        array $periods,
        ?\DateTimeImmutable $startsOn,
        ?\DateTimeImmutable $endsOn
    ): void {
        foreach ($periods as $period) {
            if (
                $startsOn instanceof \DateTimeImmutable
                && $period->startsOn() < $startsOn
            ) {
                throw new \LogicException(
                    'La nueva fecha inicial dejaría períodos fuera del año lectivo.'
                );
            }

            if (
                $endsOn instanceof \DateTimeImmutable
                && $period->endsOn() > $endsOn
            ) {
                throw new \LogicException(
                    'La nueva fecha final dejaría períodos fuera del año lectivo.'
                );
            }
        }
    }

    private function assertPeriodFitsYear(
        AcademicYear $academicYear,
        \DateTimeImmutable $startsOn,
        \DateTimeImmutable $endsOn
    ): void {
        if (
            $academicYear->startsOn() instanceof \DateTimeImmutable
            && $startsOn < $academicYear->startsOn()
        ) {
            throw new \InvalidArgumentException(
                'El período no puede iniciar antes del año lectivo.'
            );
        }

        if (
            $academicYear->endsOn() instanceof \DateTimeImmutable
            && $endsOn > $academicYear->endsOn()
        ) {
            throw new \InvalidArgumentException(
                'El período no puede finalizar después del año lectivo.'
            );
        }
    }

    private function assertNoPeriodOverlap(
        EntityManagerInterface $entityManager,
        object $tenant,
        AcademicYear $academicYear,
        \DateTimeImmutable $startsOn,
        \DateTimeImmutable $endsOn,
        ?AcademicPeriod $current
    ): void {
        $periods = $entityManager
            ->getRepository(AcademicPeriod::class)
            ->findBy([
                'tenant' => $tenant,
                'academicYear' => $academicYear,
            ]);

        foreach ($periods as $period) {
            if (
                $current instanceof AcademicPeriod
                && $period->id()->equals($current->id())
            ) {
                continue;
            }

            $overlaps = (
                $startsOn <= $period->endsOn()
                && $endsOn >= $period->startsOn()
            );

            if ($overlaps) {
                throw new \InvalidArgumentException(
                    'El período se solapa con otro período del mismo año lectivo.'
                );
            }
        }
    }

    private function nullableDate(
        mixed $value
    ): ?\DateTimeImmutable {
        $value = trim((string) $value);

        if ('' === $value) {
            return null;
        }

        return $this->parseDate($value);
    }

    private function requiredDate(
        mixed $value
    ): \DateTimeImmutable {
        $value = trim((string) $value);

        if ('' === $value) {
            throw new \InvalidArgumentException(
                'La fecha es obligatoria.'
            );
        }

        return $this->parseDate($value);
    }

    private function parseDate(
        string $value
    ): \DateTimeImmutable {
        $date = \DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $value
        );

        if (
            !$date instanceof \DateTimeImmutable
            || $date->format('Y-m-d') !== $value
        ) {
            throw new \InvalidArgumentException(
                'La fecha no es válida.'
            );
        }

        return $date;
    }
}
