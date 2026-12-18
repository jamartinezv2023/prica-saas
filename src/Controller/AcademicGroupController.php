<?php

declare(strict_types=1);

namespace App\Controller;

use App\Academic\Application\Import\GroupRosterCsvContract;
use App\Academic\Application\Import\EnrollmentImportGuard;
use App\Academic\Application\Import\GroupRosterCsvImporter;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGrade;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGroup;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicYear;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Enrollment;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\SchoolShift;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\TeachingAssignment;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/academic-groups')]
final class AcademicGroupController extends AbstractController
{
    #[Route('', name: 'app_academic_groups', methods: ['GET'])]
    public function index(
        EntityManagerInterface $entityManager
    ): Response {
        $user = $this->authenticatedUser();
        $tenant = $user->tenant();

        $groups = $entityManager
            ->getRepository(AcademicGroup::class)
            ->createQueryBuilder('g')
            ->innerJoin('g.academicYear', 'y')
            ->innerJoin('g.academicGrade', 'gr')
            ->innerJoin('g.schoolShift', 's')
            ->andWhere('g.tenant = :tenantId')
            ->setParameter('tenantId', $tenant->id(), 'uuid')
            ->orderBy('y.year', 'DESC')
            ->addOrderBy('gr.sortOrder', 'ASC')
            ->addOrderBy('g.code', 'ASC')
            ->getQuery()
            ->getResult();

        return $this->render('academic_group/index.html.twig', [
            'groups' => $groups,
            ...$this->referenceData($entityManager, $tenant),
        ]);
    }

    #[Route('', name: 'app_academic_group_create', methods: ['POST'])]
    public function create(
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $user = $this->authenticatedUser();
        $tenant = $user->tenant();

        if (!$this->isCsrfTokenValid(
            'academic_group_create',
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException(
                'Token CSRF inválido.'
            );
        }

        try {
            [$year, $grade, $shift] = $this->resolveContext(
                $request,
                $entityManager,
                $tenant
            );

            $group = new AcademicGroup(
                $tenant,
                $year,
                $grade,
                $shift,
                (string) $request->request->get('code'),
                (string) $request->request->get('name')
            );

            $entityManager->persist($group);
            $entityManager->flush();

            $this->addFlash('success', 'El grupo fue creado correctamente.');
        } catch (UniqueConstraintViolationException) {
            $this->addFlash(
                'error',
                'Ya existe un grupo con ese código en el mismo año y jornada.'
            );
        } catch (\InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_academic_groups');
    }

    #[Route('/{id}/edit', name: 'app_academic_group_edit', methods: ['GET'])]
    public function edit(
        string $id,
        EntityManagerInterface $entityManager
    ): Response {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $user = $this->authenticatedUser();
        $tenant = $user->tenant();
        $group = $this->ownedGroup($id, $entityManager, $tenant);

        return $this->render('academic_group/edit.html.twig', [
            'group' => $group,
            ...$this->referenceData($entityManager, $tenant),
        ]);
    }

    #[Route('/{id}', name: 'app_academic_group_update', methods: ['POST'])]
    public function update(
        string $id,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $user = $this->authenticatedUser();
        $tenant = $user->tenant();
        $group = $this->ownedGroup($id, $entityManager, $tenant);

        if (!$this->isCsrfTokenValid(
            'academic_group_update_' . $group->id()->toRfc4122(),
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException(
                'Token CSRF inválido.'
            );
        }

        try {
            [$year, $grade, $shift] = $this->resolveContext(
                $request,
                $entityManager,
                $tenant
            );

            $group->changeContext($year, $grade, $shift);
            $group->changeCode((string) $request->request->get('code'));
            $group->rename((string) $request->request->get('name'));

            if ('1' === (string) $request->request->get('active')) {
                $group->activate();
            } else {
                $group->deactivate();
            }

            $entityManager->flush();

            $this->addFlash(
                'success',
                'El grupo fue actualizado correctamente.'
            );
        } catch (UniqueConstraintViolationException) {
            $this->addFlash(
                'error',
                'La actualización produciría un grupo duplicado.'
            );
        } catch (\InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_academic_groups');
    }

    #[Route('/{id}/delete', name: 'app_academic_group_delete', methods: ['POST'])]
    public function delete(
        string $id,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $user = $this->authenticatedUser();
        $tenant = $user->tenant();
        $group = $this->ownedGroup($id, $entityManager, $tenant);

        if (!$this->isCsrfTokenValid(
            'academic_group_delete_' . $group->id()->toRfc4122(),
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException(
                'Token CSRF inválido.'
            );
        }

        $enrollmentCount = $entityManager
            ->getRepository(Enrollment::class)
            ->count(['academicGroup' => $group]);

        $assignmentCount = $entityManager
            ->getRepository(TeachingAssignment::class)
            ->count(['academicGroup' => $group]);

        if ($enrollmentCount > 0 || $assignmentCount > 0) {
            $this->addFlash(
                'error',
                'El grupo tiene matrículas o asignaciones docentes. '
                . 'Desactívelo en lugar de eliminarlo.'
            );

            return $this->redirectToRoute('app_academic_groups');
        }

        $entityManager->remove($group);
        $entityManager->flush();

        $this->addFlash('success', 'El grupo fue eliminado.');

        return $this->redirectToRoute('app_academic_groups');
    }

    #[Route('/{id}/roster', name: 'app_academic_group_roster', methods: ['GET'])]
    public function roster(
        string $id,
        EntityManagerInterface $entityManager
    ): Response {
        $user = $this->authenticatedUser();
        $tenant = $user->tenant();
        $group = $this->ownedGroup($id, $entityManager, $tenant);

        $enrollments = $entityManager
            ->getRepository(Enrollment::class)
            ->createQueryBuilder('e')
            ->innerJoin('e.student', 's')
            ->andWhere('IDENTITY(e.academicGroup) = :groupId')
            ->setParameter('groupId', $group->id(), 'uuid')
            ->orderBy('s.lastNames', 'ASC')
            ->addOrderBy('s.firstNames', 'ASC')
            ->getQuery()
            ->getResult();

        return $this->render('academic_group/roster.html.twig', [
            'group' => $group,
            'enrollments' => $enrollments,
        ]);
    }

    #[Route('/{id}/import', name: 'app_academic_group_import', methods: ['GET', 'POST'])]
    public function import(
        string $id,
        Request $request,
        EntityManagerInterface $entityManager,
        GroupRosterCsvImporter $importer,
        EnrollmentImportGuard $importGuard
    ): Response {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $user = $this->authenticatedUser();
        $tenant = $user->tenant();
        $group = $this->ownedGroup($id, $entityManager, $tenant);
        $preview = null;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid(
                'academic_group_import_' . $group->id()->toRfc4122(),
                (string) $request->request->get('_token')
            )) {
                throw $this->createAccessDeniedException(
                    'Token CSRF inválido.'
                );
            }

            $file = $request->files->get('csv_file');
            $mode = (string) $request->request->get('mode', 'preview');

            if (!$file instanceof UploadedFile) {
                $this->addFlash(
                    'error',
                    'Seleccione un archivo CSV.'
                );
            } else {
                try {
                    if ('preview' === $mode) {
                        $preview = $importer->preview(
                            $file,
                            $tenant,
                            $group
                        );

                        $previewFingerprint = $importGuard->fingerprint(
                            $file,
                            $tenant,
                            $group
                        );

                        $request->getSession()->set(
                            $importGuard->sessionKey($group),
                            $previewFingerprint
                        );
                    } elseif ('confirm' === $mode) {
                        if ('1' !== (string) $request->request->get('confirmed')) {
                            throw new \InvalidArgumentException(
                                'Debe confirmar explícitamente la matrícula antes de escribir datos.'
                            );
                        }

                        $sessionKey = $importGuard->sessionKey($group);
                        $previewFingerprint = $request
                            ->getSession()
                            ->get($sessionKey);

                        $importGuard->assertConfirmationMatches(
                            $file,
                            $tenant,
                            $group,
                            is_string($previewFingerprint)
                                ? $previewFingerprint
                                : null
                        );

                        $summary = $importer->import(
                            $file,
                            $tenant,
                            $group
                        );

                        $request->getSession()->remove($sessionKey);

                        $this->addFlash(
                            'success',
                            sprintf(
                                'Importación completada: %d filas, %d estudiantes nuevos, '
                                . '%d actualizados, %d matrículas nuevas y %d ya existentes.',
                                $summary['processed'],
                                $summary['created_students'],
                                $summary['updated_students'],
                                $summary['created_enrollments'],
                                $summary['existing_enrollments']
                            )
                        );

                        return $this->redirectToRoute(
                            'app_academic_group_roster',
                            ['id' => $group->id()->toRfc4122()]
                        );
                    } else {
                        throw new \InvalidArgumentException(
                            'Modo de importación no válido.'
                        );
                    }
                } catch (
                    UniqueConstraintViolationException|\InvalidArgumentException
                    $exception
                ) {
                    $this->addFlash(
                        'error',
                        'La operación fue rechazada sin cambios: '
                        . $exception->getMessage()
                    );
                }
            }
        }

        return $this->render('academic_group/import.html.twig', [
            'group' => $group,
            'preview' => $preview,
            'csv_contract_version' => GroupRosterCsvContract::VERSION,
            'csv_contract_header' => GroupRosterCsvContract::headerLine(),
        ]);
    }

    #[Route('/csv/template', name: 'app_academic_group_csv_template', methods: ['GET'])]
    public function csvTemplate(): Response
    {
        $this->authenticatedUser();

        return new Response(
            GroupRosterCsvContract::templateContent(),
            Response::HTTP_OK,
            [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => sprintf(
                    'attachment; filename="%s"',
                    GroupRosterCsvContract::filename()
                ),
                'X-Content-Type-Options' => 'nosniff',
                'X-PRICA-Enrollment-Template-Version' => GroupRosterCsvContract::VERSION,
            ]
        );
    }

    /**
     * @return array{
     *     academic_years:list<AcademicYear>,
     *     academic_grades:list<AcademicGrade>,
     *     school_shifts:list<SchoolShift>
     * }
     */
    private function referenceData(
        EntityManagerInterface $entityManager,
        Tenant $tenant
    ): array {
        return [
            'academic_years' => $entityManager
                ->getRepository(AcademicYear::class)
                ->createQueryBuilder('y')
                ->andWhere('y.tenant = :tenantId')
                ->setParameter('tenantId', $tenant->id(), 'uuid')
                ->orderBy('y.year', 'DESC')
                ->getQuery()
                ->getResult(),
            'academic_grades' => $entityManager
                ->getRepository(AcademicGrade::class)
                ->createQueryBuilder('gr')
                ->andWhere('gr.tenant = :tenantId')
                ->setParameter('tenantId', $tenant->id(), 'uuid')
                ->orderBy('gr.sortOrder', 'ASC')
                ->getQuery()
                ->getResult(),
            'school_shifts' => $entityManager
                ->getRepository(SchoolShift::class)
                ->createQueryBuilder('s')
                ->andWhere('s.tenant = :tenantId')
                ->setParameter('tenantId', $tenant->id(), 'uuid')
                ->orderBy('s.name', 'ASC')
                ->getQuery()
                ->getResult(),
        ];
    }

    /**
     * @return array{AcademicYear,AcademicGrade,SchoolShift}
     */
    private function resolveContext(
        Request $request,
        EntityManagerInterface $entityManager,
        Tenant $tenant
    ): array {
        $year = $entityManager->getRepository(AcademicYear::class)
            ->find((string) $request->request->get('academic_year_id'));

        $grade = $entityManager->getRepository(AcademicGrade::class)
            ->find((string) $request->request->get('academic_grade_id'));

        $shift = $entityManager->getRepository(SchoolShift::class)
            ->find((string) $request->request->get('school_shift_id'));

        if (
            !$year instanceof AcademicYear
            || !$grade instanceof AcademicGrade
            || !$shift instanceof SchoolShift
        ) {
            throw new \InvalidArgumentException(
                'Año, grado o jornada no son válidos.'
            );
        }

        if (
            !$year->tenant()->id()->equals($tenant->id())
            || !$grade->tenant()->id()->equals($tenant->id())
            || !$shift->tenant()->id()->equals($tenant->id())
        ) {
            throw new \InvalidArgumentException(
                'El contexto académico seleccionado no pertenece a la institución.'
            );
        }

        return [$year, $grade, $shift];
    }

    private function ownedGroup(
        string $id,
        EntityManagerInterface $entityManager,
        Tenant $tenant
    ): AcademicGroup {
        $group = $entityManager
            ->getRepository(AcademicGroup::class)
            ->find($id);

        if (
            !$group instanceof AcademicGroup
            || !$group->tenant()->id()->equals($tenant->id())
        ) {
            throw $this->createNotFoundException(
                'Grupo académico no encontrado.'
            );
        }

        return $group;
    }

    private function authenticatedUser(): User
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException(
                'No existe un usuario institucional autenticado.'
            );
        }

        return $user;
    }
}
