<?php

declare(strict_types=1);

namespace App\Controller;

use App\Academic\Application\Security\TeacherAssignmentAccessPolicy;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGroup;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Enrollment;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Student;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\TeachingAssignment;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use App\Tracking\Application\Command\RegisterTrackingRecord;
use App\Tracking\Application\Command\RegisterTrackingRecordHandler;
use App\Tracking\Application\Query\StudentTrackingHistory;
use App\Tracking\Domain\ValueObject\TrackingCategory;
use App\Tracking\Domain\ValueObject\TrackingRecordStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

final class InclusionController extends AbstractController
{
    #[Route('/inclusion/piar', name: 'app_inclusion_piar', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        EntityManagerInterface $entityManager,
        StudentTrackingHistory $history,
        RegisterTrackingRecordHandler $register,
        TeacherAssignmentAccessPolicy $assignmentPolicy
    ): Response {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException(
                'Se requiere una sesion institucional valida.'
            );
        }

        // Reuse the explicit pedagogical access policy; deny by default.
        if (!in_array('ROLE_PEDAGOGICAL_HISTORY_READER', $user->getRoles(), true)) {
            throw $this->createAccessDeniedException('No autorizado para consultar PIAR.');
        }
        $tenant = $user->tenant();
        $allowedGroupIds = [];
        $today = new \DateTimeImmutable('today');
        foreach ($entityManager->getRepository(TeachingAssignment::class)->findBy([
            'tenant' => $tenant, 'teacher' => $user, 'active' => true,
        ]) as $assignment) {
            $group = $assignment->academicGroup();
            if ($assignmentPolicy->allows($user, $group, $assignment, $today)) {
                $allowedGroupIds[$group->id()->toRfc4122()] = true;
            }
        }
        $groups = $entityManager->getRepository(AcademicGroup::class)->findBy(
            ['tenant' => $tenant, 'active' => true],
            ['name' => 'ASC']
        );

        $groups = array_values(array_filter($groups, static fn(AcademicGroup $group): bool =>
            isset($allowedGroupIds[$group->id()->toRfc4122()])));
        $input = $request->isMethod('POST') ? $request->request : $request->query;
        $groupId = trim((string) $input->get('group_id', ''));
        $studentId = trim((string) $input->get('student_id', ''));
        $selectedGroup = $this->selectedGroup($groups, $groupId);
        $students = $this->studentsForGroup($selectedGroup, $tenant, $entityManager);
        $selectedStudent = $this->selectedStudent($students, $studentId);

        // The additional pedagogical fields are optional for legacy compatibility.
        // They are persisted in the existing tracking record; no medical diagnosis is requested.
        $additionalFields = [
            'strengths' => 'Fortalezas, intereses y formas de aprendizaje',
            'learning_context' => 'Contexto y necesidades de apoyo',
            'learning_objectives' => 'Objetivos de aprendizaje priorizados',
            'resources_support' => 'Recursos, apoyos y estrategias DUA',
            'assessment_adjustments' => 'Ajustes en evaluación y criterios de logro',
            'follow_up' => 'Seguimiento, responsables y evidencias previstas',
            'family_agreements' => 'Acuerdos con familia y equipo institucional',
        ];
        $submitted = [];
        if ($request->isMethod('POST')) {
            if (!$selectedGroup instanceof AcademicGroup
                || !$selectedStudent instanceof Student) {
                throw $this->createNotFoundException(
                    'Seleccione un grupo y un estudiante validos.'
                );
            }

            if (!$this->isCsrfTokenValid(
                'piar_register_' . $selectedStudent->id()->toRfc4122(),
                (string) $request->request->get('_token')
            )) {
                throw $this->createAccessDeniedException('Token CSRF invalido.');
            }

            $title = trim((string) $request->request->get('title', ''));
            $barrier = trim((string) $request->request->get('barrier', ''));
            $adjustment = trim((string) $request->request->get('adjustment', ''));
            $responsible = trim((string) $request->request->get('responsible', ''));
            $validUntil = trim((string) $request->request->get('valid_until', ''));

            $extra = [];
            foreach ($additionalFields as $key => $label) {
                $extra[$key] = trim($request->request->getString($key));
            }
            $submitted = ['title' => $title, 'barrier' => $barrier, 'adjustment' => $adjustment,
                'responsible' => $responsible, 'valid_until' => $validUntil] + $extra;
            $extraValid = true;
            foreach ($extra as $value) {
                if (mb_strlen($value) > 1500 || preg_match('//u', $value) !== 1) {
                    $extraValid = false;
                }
            }
            $date = $validUntil === '' ? null : \DateTimeImmutable::createFromFormat('!Y-m-d', $validUntil);
            if (!$extraValid || mb_strlen($title) > 180 || mb_strlen($barrier) > 2000
                || mb_strlen($adjustment) > 4000 || mb_strlen($responsible) > 180
                || ($validUntil !== '' && (!$date || $date->format('Y-m-d') !== $validUntil))) {
                $this->addFlash('error', 'Longitud o fecha de vigencia invalida.');
            } elseif ('' === $title || '' === $barrier || '' === $adjustment
                || '' === $responsible) {
                $this->addFlash(
                    'error',
                    'Titulo, barrera, ajuste y responsable son obligatorios.'
                );
            } else {
                $content = implode("\n", [
                    'BARRERA: ' . $barrier,
                    'AJUSTE_RAZONABLE: ' . $adjustment,
                    'RESPONSABLE: ' . $responsible,
                    'VIGENCIA_HASTA: ' . ('' === $validUntil ? 'NO_DEFINIDA' : $validUntil),
                ]);

                foreach ($additionalFields as $key => $label) {
                    if ($extra[$key] !== '') {
                        $content .= "\n## " . $label . "\n" . $extra[$key];
                    }
                }
                // MariaDB TEXT is bounded in bytes, including multi-byte characters.
                if (strlen($content) > 60000) {
                    $this->addFlash('error', 'El contenido total supera la capacidad del registro.');
                } else {
                    ($register)(new RegisterTrackingRecord(
                        id: Uuid::v7()->toRfc4122(),
                        tenantId: $tenant->id()->toRfc4122(),
                        studentId: $selectedStudent->id()->toRfc4122(),
                        authorUserId: $user->id()->toRfc4122(),
                        category: TrackingCategory::INCLUSION_PIAR,
                        title: $title,
                        content: $content,
                        occurredAt: new \DateTimeImmutable(),
                        createdAt: new \DateTimeImmutable(),
                        academicGroupId: $selectedGroup->id()->toRfc4122(),
                    ));

                    $this->addFlash(
                        'success',
                        'Registro de Inclusion / PIAR guardado en la historia longitudinal.'
                    );

                    return $this->redirectToRoute('app_inclusion_piar', [
                        'group_id' => $selectedGroup->id()->toRfc4122(),
                        'student_id' => $selectedStudent->id()->toRfc4122(),
                    ]);
                }
            }
        }

        $records = [];
        if ($selectedStudent instanceof Student) {
            foreach ($history(
                $tenant->id()->toRfc4122(),
                $selectedStudent->id()->toRfc4122()
            ) as $record) {
                if (TrackingCategory::INCLUSION_PIAR !== $record->category()
                    || $record->status() !== TrackingRecordStatus::ACTIVE
                    || !$record->belongsToTenant($tenant->id()->toRfc4122())
                    || $record->studentId() !== $selectedStudent->id()->toRfc4122()
                    || $record->academicGroupId() !== $selectedGroup?->id()->toRfc4122()) {
                    continue;
                }

                $records[] = [
                    'id' => $record->id(),
                    'title' => $record->title(),
                    'content' => $record->content(),
                    'occurredAt' => $record->occurredAt(),
                ];
            }
        }

        $response = $this->render('inclusion/piar.html.twig', [
            'groups' => array_map(static fn(AcademicGroup $group): array => [
                'id' => $group->id()->toRfc4122(),
                'name' => $group->name(),
                'code' => $group->code(),
            ], $groups),
            'students' => array_map(static fn(Student $student): array => [
                'id' => $student->id()->toRfc4122(),
                'name' => $student->fullName(),
                'code' => $student->institutionalCode(),
            ], $students),
            'selectedGroupId' => $selectedGroup?->id()->toRfc4122(),
            'selectedStudentId' => $selectedStudent?->id()->toRfc4122(),
            'selectedStudentName' => $selectedStudent?->fullName(),
            'records' => $records,
            'additionalFields' => $additionalFields,
            'submitted' => $submitted,
        ], new Response(status: $request->isMethod('POST') ? 422 : 200));
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        return $response;
    }

    /** @param list<AcademicGroup> $groups */
    private function selectedGroup(array $groups, string $id): ?AcademicGroup
    {
        if ('' === $id) {
            return null;
        }

        foreach ($groups as $group) {
            if ($group->id()->toRfc4122() === $id) {
                return $group;
            }
        }

        throw $this->createNotFoundException(
            'Grupo academico no encontrado para la institucion activa.'
        );
    }

    /** @return list<Student> */
    private function studentsForGroup(
        ?AcademicGroup $group,
        Tenant $tenant,
        EntityManagerInterface $entityManager
    ): array {
        if (!$group instanceof AcademicGroup) {
            return [];
        }

        $students = [];
        $enrollments = $entityManager->getRepository(Enrollment::class)->findBy([
            'tenant' => $tenant,
            'academicGroup' => $group,
            'status' => Enrollment::STATUS_ACTIVE,
        ]);

        foreach ($enrollments as $enrollment) {
            $student = $enrollment->student();
            if ($enrollment->enrolledOn() <= new \DateTimeImmutable('today') && $enrollment->tenant()->id()->equals($tenant->id()) && $enrollment->academicGroup()->id()->equals($group->id()) && $student->isActive() && $student->tenant()->id()->equals($tenant->id())) {
                $students[] = $student;
            }
        }

        usort(
            $students,
            static fn(Student $a, Student $b): int =>
                strcasecmp($a->fullName(), $b->fullName())
        );

        return $students;
    }

    /** @param list<Student> $students */
    private function selectedStudent(array $students, string $id): ?Student
    {
        if ('' === $id) {
            return null;
        }

        foreach ($students as $student) {
            if ($student->id()->toRfc4122() === $id) {
                return $student;
            }
        }

        throw $this->createNotFoundException(
            'El estudiante no pertenece al grupo seleccionado.'
        );
    }
}
