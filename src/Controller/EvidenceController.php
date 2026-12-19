<?php

declare(strict_types=1);

namespace App\Controller;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGroup;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicPeriod;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Enrollment;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Subject;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\SubjectArea;
use App\Evidence\Application\Query\EvidenceSearch;
use App\Evidence\Application\Service\EvidenceSupportStorage;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\AuditEvent;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\Evidence;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\EvidenceAcademicContext;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\EvidenceFile;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Campus;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

final class EvidenceController extends AbstractController
{
    #[Route('/evidences', name: 'app_evidences', methods: ['GET'])]
    public function index(
        Request $request,
        EvidenceSearch $evidenceSearch
    ): Response {
        $user = $this->authenticatedUser();
        $tenant = $user->tenant();
        $filters = $evidenceSearch->normalizeFilters($request->query->all());
        $data = $evidenceSearch->page($tenant, $filters, $request->query->getInt('page', 1), $user);
        return $this->render('evidence/index.html.twig', $data + [
            'filters' => $filters, 'filterOptions' => $evidenceSearch->filterOptions($tenant),
        ]);
    }

    #[Route('/evidences/new', name: 'app_evidence_new', methods: ['GET'])]
    public function new(EntityManagerInterface $entityManager): Response
    {
        $user = $this->authenticatedUser();
        $tenant = $user->tenant();

        if (null !== $blocked = $this->registrationBlocked($entityManager, $tenant)) {
            return $blocked;
        }

        return $this->render('evidence/form.html.twig', [
            'areas' => $this->activeAreas($entityManager, $tenant),
            'activePeriod' => $this->activePeriod($entityManager, $tenant),
            'campuses' => $this->activeCampuses($entityManager, $tenant),
            'groups' => $this->activeGroups($entityManager, $tenant),
            'enrollments' => $this->activeEnrollments($entityManager, $tenant),
            'subjects' => $this->activeSubjects($entityManager, $tenant),
        ]);
    }

    #[Route('/evidences', name: 'app_evidence_create', methods: ['POST'])]
    public function create(
        Request $request,
        EntityManagerInterface $entityManager,
        EvidenceSupportStorage $supportStorage
    ): Response {
        $user = $this->authenticatedUser();
        $tenant = $user->tenant();

        if (!$this->isCsrfTokenValid(
            'evidence_create',
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }

        if (null !== $blocked = $this->registrationBlocked($entityManager, $tenant)) {
            return $blocked;
        }

        $title = trim((string) $request->request->get('title'));
        $description = $this->nullableValue(
            $request->request->get('description')
        );
        $dateValue = trim((string) $request->request->get('evidence_date'));
        $areaIdValue = trim((string) $request->request->get('area_id'));
        $campusIdValue = trim((string) $request->request->get('campus_id'));
        $groupIdValue = trim((string) $request->request->get('academic_group_id'));
        $enrollmentIdValue = trim((string) $request->request->get('enrollment_id'));
        $subjectIdValue = trim((string) $request->request->get('subject_id'));

        $areas = $this->activeAreas($entityManager, $tenant);
        $campuses = $this->activeCampuses($entityManager, $tenant);

        try {
            if ('' === $title) {
                throw new \InvalidArgumentException('El título es obligatorio.');
            }

            $evidenceDate = $this->requiredDate($dateValue);
            $area = $this->selectedArea(
                $entityManager,
                $tenant,
                $areaIdValue
            );
            $campus = $this->selectedCampus(
                $entityManager,
                $tenant,
                $campusIdValue
            );
            $activePeriod = $this->activePeriod($entityManager, $tenant);
            $academicGroup = $this->selectedGroup(
                $entityManager,
                $tenant,
                $groupIdValue,
                $campus,
                $activePeriod
            );
            $enrollment = $this->selectedEnrollment(
                $entityManager,
                $tenant,
                $enrollmentIdValue,
                $academicGroup
            );
            $subject = $this->selectedSubject(
                $entityManager,
                $tenant,
                $subjectIdValue,
                $area
            );

            $uploadedFiles = $request->files->all('supports');
            $candidates = $supportStorage->prepareMany($uploadedFiles);

            $evidence = new Evidence(
                $tenant,
                $user,
                $campus,
                $activePeriod,
                $area,
                $title,
                $description,
                $evidenceDate
            );

            $storedKeys = [];
            $connection = $entityManager->getConnection();
            $connection->beginTransaction();

            try {
                $entityManager->persist($evidence);

                if (null !== $academicGroup || null !== $subject || null !== $enrollment) {
                    $entityManager->persist(
                        new EvidenceAcademicContext(
                            $evidence,
                            $tenant,
                            $academicGroup,
                            $subject,
                            $enrollment
                        )
                    );
                }

                foreach ($candidates as $candidate) {
                    $storageKey = $supportStorage->store(
                        $candidate,
                        $tenant->id(),
                        $evidence->id()
                    );
                    $storedKeys[] = $storageKey;

                    $evidenceFile = new EvidenceFile(
                        $tenant,
                        $evidence,
                        'SUPPORT',
                        $storageKey,
                        $candidate->originalName(),
                        $candidate->extension(),
                        $candidate->mimeType(),
                        $candidate->sizeBytes(),
                        $candidate->checksumSha256()
                    );

                    $entityManager->persist($evidenceFile);
                    $entityManager->persist(
                        $this->auditEvent(
                            $request,
                            $user,
                            'EVIDENCE_SUPPORT_UPLOADED',
                            'EvidenceFile',
                            $evidenceFile->id()->toRfc4122(),
                            [
                                'evidence_id' => $evidence->id()->toRfc4122(),
                                'mime_type' => $candidate->mimeType(),
                                'size_bytes' => $candidate->sizeBytes(),
                                'checksum_sha256' => $candidate->checksumSha256(),
                            ]
                        )
                    );
                }

                $entityManager->flush();
                $connection->commit();
            } catch (\Throwable $exception) {
                if ($connection->isTransactionActive()) {
                    $connection->rollBack();
                }

                foreach ($storedKeys as $storageKey) {
                    $supportStorage->deleteIfExists($storageKey);
                }

                throw $exception;
            }

            $this->addFlash(
                'success',
                [] === $candidates
                    ? 'La evidencia fue registrada correctamente.'
                    : sprintf(
                        'La evidencia fue registrada con %d soporte(s).',
                        count($candidates)
                    )
            );

            return $this->redirectToRoute('app_evidence_show', [
                'id' => $evidence->id()->toRfc4122(),
            ]);
        } catch (\InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->render(
                'evidence/form.html.twig',
                [
                    'areas' => $areas,
                    'campuses' => $campuses,
                    'groups' => $this->activeGroups($entityManager, $tenant),
                    'enrollments' => $this->activeEnrollments($entityManager, $tenant),
                    'subjects' => $this->activeSubjects($entityManager, $tenant),
                    'activePeriod' => $this->activePeriod(
                        $entityManager,
                        $tenant
                    ),
                    'submitted' => [
                        'title' => $title,
                        'description' => $description,
                        'evidence_date' => $dateValue,
                        'area_id' => $areaIdValue,
                        'campus_id' => $campusIdValue,
                        'academic_group_id' => $groupIdValue,
                        'enrollment_id' => $enrollmentIdValue,
                        'subject_id' => $subjectIdValue,
                    ],
                ],
                new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY)
            );
        }
    }

    #[Route(
        '/evidences/{id}',
        name: 'app_evidence_show',
        requirements: ['id' => '[0-9a-fA-F-]{36}'],
        methods: ['GET']
    )]
    public function show(
        string $id,
        EntityManagerInterface $entityManager
    ): Response {
        $user = $this->authenticatedUser();
        $evidence = $this->evidenceForTenant(
            $entityManager,
            $user,
            $id
        );

        $files = $entityManager
            ->getRepository(EvidenceFile::class)
            ->findBy(
                [
                    'tenant' => $user->tenant(),
                    'evidence' => $evidence,
                ],
                ['createdAt' => 'ASC']
            );

        $academicContext = $entityManager
            ->getRepository(EvidenceAcademicContext::class)
            ->findOneBy([
                'tenant' => $user->tenant(),
                'evidence' => $evidence,
            ]);

        return $this->render('evidence/show.html.twig', [
            'evidence' => $evidence,
            'files' => $files,
            'academicContext' => $academicContext,
        ]);
    }

    #[Route(
        '/evidences/{id}/supports',
        name: 'app_evidence_support_add',
        requirements: ['id' => '[0-9a-fA-F-]{36}'],
        methods: ['POST']
    )]
    public function addSupports(
        string $id,
        Request $request,
        EntityManagerInterface $entityManager,
        EvidenceSupportStorage $supportStorage
    ): Response {
        $user = $this->authenticatedUser();
        $evidence = $this->evidenceForTenant(
            $entityManager,
            $user,
            $id
        );
        if (!$evidence->author()->id()->equals($user->id()) && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid(
            'evidence_support_add_' . $evidence->id()->toRfc4122(),
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }

        $existingFiles = $entityManager
            ->getRepository(EvidenceFile::class)
            ->findBy([
                'tenant' => $user->tenant(),
                'evidence' => $evidence,
            ]);

        $existingChecksums = array_map(
            static fn(EvidenceFile $file): string => $file->checksumSha256(),
            $existingFiles
        );

        try {
            $candidates = $supportStorage->prepareMany(
                $request->files->all('supports'),
                $existingChecksums
            );

            if ([] === $candidates) {
                throw new \InvalidArgumentException(
                    'Seleccione al menos un archivo de soporte.'
                );
            }

            $storedKeys = [];
            $connection = $entityManager->getConnection();
            $connection->beginTransaction();

            try {
                foreach ($candidates as $candidate) {
                    $storageKey = $supportStorage->store(
                        $candidate,
                        $user->tenant()->id(),
                        $evidence->id()
                    );
                    $storedKeys[] = $storageKey;

                    $evidenceFile = new EvidenceFile(
                        $user->tenant(),
                        $evidence,
                        'SUPPORT',
                        $storageKey,
                        $candidate->originalName(),
                        $candidate->extension(),
                        $candidate->mimeType(),
                        $candidate->sizeBytes(),
                        $candidate->checksumSha256()
                    );

                    $entityManager->persist($evidenceFile);
                    $entityManager->persist(
                        $this->auditEvent(
                            $request,
                            $user,
                            'EVIDENCE_SUPPORT_UPLOADED',
                            'EvidenceFile',
                            $evidenceFile->id()->toRfc4122(),
                            [
                                'evidence_id' => $evidence->id()->toRfc4122(),
                                'mime_type' => $candidate->mimeType(),
                                'size_bytes' => $candidate->sizeBytes(),
                                'checksum_sha256' => $candidate->checksumSha256(),
                            ]
                        )
                    );
                }

                $entityManager->flush();
                $connection->commit();
            } catch (\Throwable $exception) {
                if ($connection->isTransactionActive()) {
                    $connection->rollBack();
                }

                foreach ($storedKeys as $storageKey) {
                    $supportStorage->deleteIfExists($storageKey);
                }

                throw $exception;
            }

            $this->addFlash(
                'success',
                sprintf('%d soporte(s) agregado(s) correctamente.', count($candidates))
            );
        } catch (\InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_evidence_show', [
            'id' => $evidence->id()->toRfc4122(),
        ]);
    }

    #[Route(
        '/evidences/{evidenceId}/supports/{fileId}/download',
        name: 'app_evidence_support_download',
        requirements: [
            'evidenceId' => '[0-9a-fA-F-]{36}',
            'fileId' => '[0-9a-fA-F-]{36}',
        ],
        methods: ['GET']
    )]
    public function downloadSupport(
        string $evidenceId,
        string $fileId,
        Request $request,
        EntityManagerInterface $entityManager,
        EvidenceSupportStorage $supportStorage
    ): Response {
        $user = $this->authenticatedUser();
        $evidence = $this->evidenceForTenant(
            $entityManager,
            $user,
            $evidenceId
        );
        $file = $this->fileForEvidence(
            $entityManager,
            $user,
            $evidence,
            $fileId
        );

        $path = $supportStorage->absolutePath($file->storageKey());

        $entityManager->persist(
            $this->auditEvent(
                $request,
                $user,
                'EVIDENCE_SUPPORT_DOWNLOADED',
                'EvidenceFile',
                $file->id()->toRfc4122(),
                ['evidence_id' => $evidence->id()->toRfc4122()]
            )
        );
        $entityManager->flush();

        $response = new BinaryFileResponse($path);
        $response->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $file->originalName()
        );
        $response->headers->set('Content-Type', $file->mimeType());
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set(
            'Cache-Control',
            'private, no-store, max-age=0'
        );

        return $response;
    }

    #[Route(
        '/evidences/{evidenceId}/supports/{fileId}/preview',
        name: 'app_evidence_support_preview',
        requirements: [
            'evidenceId' => '[0-9a-fA-F-]{36}',
            'fileId' => '[0-9a-fA-F-]{36}',
        ],
        methods: ['GET']
    )]
    public function previewSupport(
        string $evidenceId,
        string $fileId,
        EntityManagerInterface $entityManager,
        EvidenceSupportStorage $supportStorage
    ): Response {
        $user = $this->authenticatedUser();
        $evidence = $this->evidenceForTenant(
            $entityManager,
            $user,
            $evidenceId
        );
        $file = $this->fileForEvidence(
            $entityManager,
            $user,
            $evidence,
            $fileId
        );

        if (!$supportStorage->isPreviewable($file->mimeType())) {
            throw $this->createNotFoundException(
                'Este tipo de soporte no admite vista previa segura.'
            );
        }

        $absolute = $supportStorage->absolutePath($file->storageKey());
        if (!is_file($absolute) || !hash_equals(strtolower($file->checksumSha256()), (string) hash_file('sha256', $absolute))) {
            throw $this->createNotFoundException();
        }
        $response = new BinaryFileResponse($absolute);
        $response->headers->set('Content-Security-Policy', "default-src 'none'; sandbox");
        $response->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_INLINE,
            $file->originalName()
        );
        $response->headers->set('Content-Type', $file->mimeType());
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set(
            'Cache-Control',
            'private, no-store, max-age=0'
        );

        return $response;
    }

    #[Route(
        '/evidences/{evidenceId}/supports/{fileId}',
        name: 'app_evidence_support_delete',
        requirements: [
            'evidenceId' => '[0-9a-fA-F-]{36}',
            'fileId' => '[0-9a-fA-F-]{36}',
        ],
        methods: ['POST']
    )]
    public function deleteSupport(
        string $evidenceId,
        string $fileId,
        Request $request,
        EntityManagerInterface $entityManager,
        EvidenceSupportStorage $supportStorage
    ): Response {
        $user = $this->authenticatedUser();
        $evidence = $this->evidenceForTenant(
            $entityManager,
            $user,
            $evidenceId
        );
        if (!$evidence->author()->id()->equals($user->id()) && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }
        $file = $this->fileForEvidence(
            $entityManager,
            $user,
            $evidence,
            $fileId
        );

        if (!$this->isCsrfTokenValid(
            'evidence_support_delete_' . $file->id()->toRfc4122(),
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }

        $storageKey = $file->storageKey();

        $entityManager->persist(
            $this->auditEvent(
                $request,
                $user,
                'EVIDENCE_SUPPORT_DELETED',
                'EvidenceFile',
                $file->id()->toRfc4122(),
                [
                    'evidence_id' => $evidence->id()->toRfc4122(),
                    'checksum_sha256' => $file->checksumSha256(),
                ]
            )
        );
        $entityManager->remove($file);
        $entityManager->flush();

        $supportStorage->deleteIfExists($storageKey);

        $this->addFlash('success', 'El soporte fue eliminado correctamente.');

        return $this->redirectToRoute('app_evidence_show', [
            'id' => $evidence->id()->toRfc4122(),
        ]);
    }


    #[Route(
        '/evidences/{id}/edit',
        name: 'app_evidence_edit',
        requirements: ['id' => '[0-9a-fA-F-]{36}'],
        methods: ['GET']
    )]
    public function edit(
        string $id,
        EntityManagerInterface $entityManager
    ): Response {
        $user = $this->authenticatedUser();

        $evidence = $this->evidenceForTenant(
            $entityManager,
            $user,
            $id
        );
        if (!$evidence->author()->id()->equals($user->id()) && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }

        return $this->render(
            'evidence/edit.html.twig',
            [
                'evidence' => $evidence,
            ]
        );
    }

    #[Route(
        '/evidences/{id}',
        name: 'app_evidence_update',
        requirements: ['id' => '[0-9a-fA-F-]{36}'],
        methods: ['POST']
    )]
    public function update(
        string $id,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        $user = $this->authenticatedUser();

        $evidence = $this->evidenceForTenant(
            $entityManager,
            $user,
            $id
        );
        if (!$evidence->author()->id()->equals($user->id()) && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid(
            'evidence_update_' .
            $evidence->id()->toRfc4122(),
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException(
                'Token CSRF no valido.'
            );
        }

        try {
            $beforeVersion = $evidence->version();

            $evidence->updateContent(
                (string) $request->request->get(
                    'title'
                ),
                $this->nullableValue(
                    $request->request->get(
                        'description'
                    )
                ),
                $this->requiredDate(
                    $request->request->get(
                        'evidence_date'
                    )
                )
            );

            $entityManager->persist(
                $this->auditEvent(
                    $request,
                    $user,
                    'EVIDENCE_UPDATED',
                    'Evidence',
                    $evidence->id()->toRfc4122(),
                    [
                        'version_before' =>
                            $beforeVersion,
                        'version_after' =>
                            $evidence->version(),
                    ]
                )
            );

            $entityManager->flush();

            $this->addFlash(
                'success',
                'Evidencia actualizada correctamente.'
            );

            return $this->redirectToRoute(
                'app_evidence_show',
                [
                    'id' =>
                        $evidence->id()->toRfc4122(),
                ]
            );
        } catch (\InvalidArgumentException $exception) {
            $this->addFlash(
                'error',
                $exception->getMessage()
            );

            return $this->render(
                'evidence/edit.html.twig',
                [
                    'evidence' => $evidence,
                ],
                new Response(
                    '',
                    Response::HTTP_UNPROCESSABLE_ENTITY
                )
            );
        }
    }

    #[Route(
        '/evidences/{id}/delete',
        name: 'app_evidence_delete',
        requirements: ['id' => '[0-9a-fA-F-]{36}'],
        methods: ['POST']
    )]
    public function delete(
        string $id,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        $user = $this->authenticatedUser();

        $evidence = $this->evidenceForTenant(
            $entityManager,
            $user,
            $id
        );
        if (!$evidence->author()->id()->equals($user->id()) && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid(
            'evidence_delete_' .
            $evidence->id()->toRfc4122(),
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException(
                'Token CSRF no valido.'
            );
        }

        $supportCount = $entityManager
            ->getRepository(EvidenceFile::class)
            ->count(
                [
                    'evidence' => $evidence,
                ]
            );

        if ($supportCount > 0) {
            $this->addFlash(
                'error',
                'No se puede eliminar una evidencia ' .
                'con soportes. Elimine primero sus ' .
                'soportes para preservar la integridad ' .
                'documental.'
            );

            return $this->redirectToRoute(
                'app_evidence_show',
                [
                    'id' =>
                        $evidence->id()->toRfc4122(),
                ]
            );
        }

        $contexts = $entityManager
            ->getRepository(
                EvidenceAcademicContext::class
            )
            ->findBy(
                [
                    'evidence' => $evidence,
                ]
            );

        foreach ($contexts as $context) {
            $entityManager->remove($context);
        }

        $entityManager->persist(
            $this->auditEvent(
                $request,
                $user,
                'EVIDENCE_DELETED',
                'Evidence',
                $evidence->id()->toRfc4122(),
                [
                    'version' =>
                        $evidence->version(),
                    'academic_context_count' =>
                        count($contexts),
                ]
            )
        );

        $entityManager->remove($evidence);
        $entityManager->flush();

        $this->addFlash(
            'success',
            'Evidencia eliminada correctamente.'
        );

        return $this->redirectToRoute(
            'app_evidences'
        );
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

    private function registrationBlocked(EntityManagerInterface $entityManager, Tenant $tenant): ?Response
    {
        $issues = [];
        if (1 !== $entityManager->getRepository(AcademicPeriod::class)->count([
            'tenant' => $tenant, 'status' => AcademicPeriod::STATUS_ACTIVE,
        ])) {
            $issues[] = 'Debe existir exactamente un período académico activo.';
        }
        if (0 === $entityManager->getRepository(Campus::class)->count([
            'tenant' => $tenant, 'active' => true,
        ])) {
            $issues[] = 'Debe existir al menos una sede activa.';
        }
        if ([] === $this->activeAreas($entityManager, $tenant)) {
            $issues[] = 'Debe existir al menos un área académica activa.';
        }
        if ([] === $issues) {
            return null;
        }
        return $this->render('setup/blocked.html.twig', [
            'heading' => 'Registro de evidencias pendiente de configuración',
            'issues' => $issues,
        ], new Response(status: Response::HTTP_CONFLICT));
    }

    private function activePeriod(
        EntityManagerInterface $entityManager,
        Tenant $tenant
    ): AcademicPeriod {
        $periods = $entityManager
            ->getRepository(AcademicPeriod::class)
            ->findBy([
                'tenant' => $tenant,
                'status' => AcademicPeriod::STATUS_ACTIVE,
            ]);

        if (1 !== count($periods)) {
            throw new \LogicException(
                'Debe existir exactamente un período académico activo.'
            );
        }

        return $periods[0];
    }

    /** @return list<SubjectArea> */
    private function activeAreas(
        EntityManagerInterface $entityManager,
        Tenant $tenant
    ): array {
        return $entityManager
            ->getRepository(SubjectArea::class)
            ->findBy(
                ['tenant' => $tenant, 'active' => true],
                ['name' => 'ASC']
            );
    }

    private function selectedArea(
        EntityManagerInterface $entityManager,
        Tenant $tenant,
        string $areaIdValue
    ): SubjectArea {
        if ('' === $areaIdValue) {
            throw new \InvalidArgumentException('Debe seleccionar un área.');
        }

        try {
            $areaUuid = Uuid::fromString($areaIdValue);
        } catch (\InvalidArgumentException) {
            throw new \InvalidArgumentException(
                'El área seleccionada no es válida.'
            );
        }

        $area = $entityManager
            ->getRepository(SubjectArea::class)
            ->find($areaUuid);

        if (
            !$area instanceof SubjectArea
            || !$area->tenant()->id()->equals($tenant->id())
        ) {
            throw new \InvalidArgumentException(
                'El área seleccionada no pertenece a la institución.'
            );
        }

        if (!$area->isActive()) {
            throw new \InvalidArgumentException(
                'El área seleccionada no está activa.'
            );
        }

        return $area;
    }

    /** @return list<Campus> */
    private function activeCampuses(
        EntityManagerInterface $entityManager,
        Tenant $tenant
    ): array {
        $campuses = $entityManager
            ->getRepository(Campus::class)
            ->findBy(
                ['tenant' => $tenant, 'active' => true],
                ['name' => 'ASC']
            );

        if ([] === $campuses) {
            throw new \LogicException(
                'Debe existir al menos una sede activa para registrar evidencias.'
            );
        }

        return $campuses;
    }

    private function selectedCampus(
        EntityManagerInterface $entityManager,
        Tenant $tenant,
        string $campusIdValue
    ): Campus {
        if ('' === $campusIdValue) {
            throw new \InvalidArgumentException('Debe seleccionar una sede.');
        }

        try {
            $campusUuid = Uuid::fromString($campusIdValue);
        } catch (\InvalidArgumentException) {
            throw new \InvalidArgumentException(
                'La sede seleccionada no es válida.'
            );
        }

        $campus = $entityManager
            ->getRepository(Campus::class)
            ->find($campusUuid);

        if (
            !$campus instanceof Campus
            || !$campus->tenant()->id()->equals($tenant->id())
        ) {
            throw new \InvalidArgumentException(
                'La sede seleccionada no pertenece a la institución.'
            );
        }

        if (!$campus->isActive()) {
            throw new \InvalidArgumentException(
                'La sede seleccionada no está activa.'
            );
        }

        return $campus;
    }


    /** @return list<AcademicGroup> */
    private function activeGroups(
        EntityManagerInterface $entityManager,
        Tenant $tenant
    ): array {
        return $entityManager
            ->getRepository(AcademicGroup::class)
            ->findBy(
                ['tenant' => $tenant, 'active' => true],
                ['name' => 'ASC']
            );
    }

    /** @return list<Enrollment> */
    private function activeEnrollments(
        EntityManagerInterface $entityManager,
        Tenant $tenant
    ): array {
        return $entityManager
            ->getRepository(Enrollment::class)
            ->findBy(
                ['tenant' => $tenant, 'status' => Enrollment::STATUS_ACTIVE],
                ['enrolledOn' => 'DESC']
            );
    }

    private function selectedEnrollment(
        EntityManagerInterface $entityManager,
        Tenant $tenant,
        string $enrollmentIdValue,
        ?AcademicGroup $academicGroup
    ): ?Enrollment {
        if ('' === $enrollmentIdValue) {
            return null;
        }

        if (null === $academicGroup) {
            throw new \InvalidArgumentException(
                'Seleccione el grupo acadÃ©mico de la matrÃ­cula.'
            );
        }

        try {
            $uuid = Uuid::fromString($enrollmentIdValue);
        } catch (\InvalidArgumentException) {
            throw new \InvalidArgumentException(
                'La matrÃ­cula seleccionada no es vÃ¡lida.'
            );
        }

        $enrollment = $entityManager
            ->getRepository(Enrollment::class)
            ->find($uuid);

        if (
            !$enrollment instanceof Enrollment
            || !$enrollment->tenant()->id()->equals($tenant->id())
        ) {
            throw new \InvalidArgumentException(
                'La matrÃ­cula seleccionada no pertenece a la instituciÃ³n.'
            );
        }

        if (Enrollment::STATUS_ACTIVE !== $enrollment->status()) {
            throw new \InvalidArgumentException(
                'La matrÃ­cula seleccionada no estÃ¡ activa.'
            );
        }

        if (!$enrollment->academicGroup()->id()->equals($academicGroup->id())) {
            throw new \InvalidArgumentException(
                'La matrÃ­cula seleccionada no pertenece al grupo acadÃ©mico seleccionado.'
            );
        }

        return $enrollment;
    }

    /** @return list<Subject> */
    private function activeSubjects(
        EntityManagerInterface $entityManager,
        Tenant $tenant
    ): array {
        return $entityManager
            ->getRepository(Subject::class)
            ->findBy(
                ['tenant' => $tenant, 'active' => true],
                ['name' => 'ASC']
            );
    }

    private function selectedGroup(
        EntityManagerInterface $entityManager,
        Tenant $tenant,
        string $groupIdValue,
        Campus $campus,
        AcademicPeriod $activePeriod
    ): ?AcademicGroup {
        if ('' === $groupIdValue) {
            return null;
        }

        try {
            $uuid = Uuid::fromString($groupIdValue);
        } catch (\InvalidArgumentException) {
            throw new \InvalidArgumentException('El grupo seleccionado no es válido.');
        }

        $group = $entityManager->getRepository(AcademicGroup::class)->find($uuid);

        if (
            !$group instanceof AcademicGroup
            || !$group->tenant()->id()->equals($tenant->id())
            || !$group->isActive()
        ) {
            throw new \InvalidArgumentException(
                'El grupo seleccionado no pertenece al contexto institucional activo.'
            );
        }

        if (!$group->schoolShift()->campus()->id()->equals($campus->id())) {
            throw new \InvalidArgumentException(
                'El grupo seleccionado no pertenece a la sede seleccionada.'
            );
        }

        if (!$group->academicYear()->id()->equals($activePeriod->academicYear()->id())) {
            throw new \InvalidArgumentException(
                'El grupo seleccionado no pertenece al año académico del período activo.'
            );
        }

        return $group;
    }

    private function selectedSubject(
        EntityManagerInterface $entityManager,
        Tenant $tenant,
        string $subjectIdValue,
        SubjectArea $area
    ): ?Subject {
        if ('' === $subjectIdValue) {
            return null;
        }

        try {
            $uuid = Uuid::fromString($subjectIdValue);
        } catch (\InvalidArgumentException) {
            throw new \InvalidArgumentException('La asignatura seleccionada no es válida.');
        }

        $subject = $entityManager->getRepository(Subject::class)->find($uuid);

        if (
            !$subject instanceof Subject
            || !$subject->tenant()->id()->equals($tenant->id())
            || !$subject->isActive()
        ) {
            throw new \InvalidArgumentException(
                'La asignatura seleccionada no pertenece a la institución.'
            );
        }

        if (!$subject->subjectArea()->id()->equals($area->id())) {
            throw new \InvalidArgumentException(
                'La asignatura seleccionada no pertenece al área seleccionada.'
            );
        }

        return $subject;
    }

    private function evidenceForTenant(
        EntityManagerInterface $entityManager,
        User $user,
        string $id
    ): Evidence {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            throw $this->createNotFoundException('Evidencia no encontrada.');
        }

        $evidence = $entityManager
            ->getRepository(Evidence::class)
            ->find($uuid);

        if (
            !$evidence instanceof Evidence
            || !$evidence->tenant()->id()->equals($user->tenant()->id())
        ) {
            throw $this->createNotFoundException('Evidencia no encontrada.');
        }

        if ($evidence->visibility() === Evidence::VISIBILITY_PRIVATE && !$evidence->author()->id()->equals($user->id())) {
            throw $this->createNotFoundException();
        }
        return $evidence;
    }

    private function fileForEvidence(
        EntityManagerInterface $entityManager,
        User $user,
        Evidence $evidence,
        string $fileId
    ): EvidenceFile {
        try {
            $uuid = Uuid::fromString($fileId);
        } catch (\InvalidArgumentException) {
            throw $this->createNotFoundException('Soporte no encontrado.');
        }

        $file = $entityManager
            ->getRepository(EvidenceFile::class)
            ->find($uuid);

        if (
            !$file instanceof EvidenceFile
            || !$file->tenant()->id()->equals($user->tenant()->id())
            || !$file->evidence()->id()->equals($evidence->id())
        ) {
            throw $this->createNotFoundException('Soporte no encontrado.');
        }

        return $file;
    }

    /** @param array<string, mixed> $details */
    private function auditEvent(
        Request $request,
        User $user,
        string $eventCode,
        string $resourceType,
        string $resourceId,
        array $details
    ): AuditEvent {
        return new AuditEvent(
            $eventCode,
            $user->tenant()->id(),
            $user->id(),
            $resourceType,
            $resourceId,
            $request->getClientIp(),
            mb_substr((string) $request->headers->get('User-Agent'), 0, 255),
            $details
        );
    }

    private function requiredDate(mixed $value): \DateTimeImmutable
    {
        $value = trim((string) $value);

        if ('' === $value) {
            throw new \InvalidArgumentException(
                'La fecha de la evidencia es obligatoria.'
            );
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if (
            !$date instanceof \DateTimeImmutable
            || $date->format('Y-m-d') !== $value
        ) {
            throw new \InvalidArgumentException(
                'La fecha de la evidencia no es válida.'
            );
        }

        return $date;
    }

    private function nullableValue(mixed $value): ?string
    {
        $value = trim((string) $value);

        return '' === $value ? null : $value;
    }
}
