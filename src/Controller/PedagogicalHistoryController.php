<?php

declare(strict_types=1);

namespace App\Controller;

use App\Academic\Application\Security\TeacherAssignmentAccessPolicy;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGroup;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Enrollment;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Student;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\TeachingAssignment;
use App\Gid\Application\Service\AcademicCircuit;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tracking\Application\Query\PedagogicalHistory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class PedagogicalHistoryController extends AbstractController
{
    #[Route('/pedagogical-history', name: 'app_pedagogical_history', methods: ['GET'])]
    public function index(
        Request $request,
        EntityManagerInterface $entityManager,
        PedagogicalHistory $pedagogicalHistory,
        TeacherAssignmentAccessPolicy $assignmentPolicy
    ): Response {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException('Se requiere una sesión institucional válida.');
        }

        // Explicit opt-in only. Administrative roles are never implicit readers.
        if (!in_array('ROLE_PEDAGOGICAL_HISTORY_READER', $user->getRoles(), true)) {
            throw $this->createAccessDeniedException('No autorizado para consultar historia pedagógica.');
        }
        $tenant = $user->tenant();
        $today = new \DateTimeImmutable('today');
        $assignments = $entityManager->getRepository(TeachingAssignment::class)->findBy([
            'tenant' => $tenant,
            'teacher' => $user,
            'active' => true,
        ]);
        $allowedGroupIds = [];
        $allowedSubjects = [];
        $allowedAssignments = [];
        foreach ($assignments as $assignment) {
            $assignedGroup = $assignment->academicGroup();
            if ($assignmentPolicy->allows($user, $assignedGroup, $assignment, $today)) {
                $allowedGroupIds[$assignedGroup->id()->toRfc4122()] = true;
                $allowedAssignments[$assignedGroup->id()->toRfc4122()][] = $assignment;
                $allowedSubjects[$assignedGroup->id()->toRfc4122()][] = $assignment->subject()->id()->toRfc4122();
            }
        }
        $groups = $entityManager->getRepository(AcademicGroup::class)->findBy(
            ['tenant' => $tenant, 'active' => true],
            ['name' => 'ASC']
        );

        $groups = array_values(array_filter(
            $groups,
            static fn(AcademicGroup $group): bool => isset($allowedGroupIds[$group->id()->toRfc4122()])
        ));
        $groupId = trim((string) $request->query->get('group_id', ''));
        $studentId = trim((string) $request->query->get('student_id', ''));
        $selectedGroup = null;

        foreach ($groups as $group) {
            if ($group->id()->toRfc4122() === $groupId) {
                $selectedGroup = $group;
                break;
            }
        }

        if ('' !== $groupId && !$selectedGroup instanceof AcademicGroup) {
            throw $this->createNotFoundException('Grupo académico no encontrado para la institución activa.');
        }

        $students = [];
        if ($selectedGroup instanceof AcademicGroup) {
            $enrollments = $entityManager->getRepository(Enrollment::class)->findBy([
                'tenant' => $tenant,
                'academicGroup' => $selectedGroup,
                'status' => Enrollment::STATUS_ACTIVE,
            ]);
            foreach ($enrollments as $enrollment) {
                $student = $enrollment->student();
                if ($enrollment->enrolledOn() <= $today
                    && $enrollment->tenant()->id()->equals($tenant->id())
                    && $enrollment->academicGroup()->id()->equals($selectedGroup->id())
                    && $student->tenant()->id()->equals($tenant->id())
                    && $student->isActive()) {
                    $students[] = $student;
                }
            }
            usort($students, static fn(Student $a, Student $b): int =>
                strcasecmp($a->fullName(), $b->fullName()));
        }

        $selectedStudent = null;
        foreach ($students as $student) {
            if ($student->id()->toRfc4122() === $studentId) {
                $selectedStudent = $student;
                break;
            }
        }

        if ('' !== $studentId && !$selectedStudent instanceof Student) {
            throw $this->createNotFoundException('El estudiante no pertenece al grupo seleccionado.');
        }

        $records = [];
        $academicRecords = [];
        if ($selectedStudent instanceof Student) {
            foreach ($pedagogicalHistory->forAuthorizedGroup(
                $tenant->id()->toRfc4122(),
                $selectedStudent->id()->toRfc4122(),
                $groupId,
                $allowedSubjects[$groupId] ?? []
            ) as $record) {
                $records[] = [
                    'id' => $record->id(),
                    'category' => $record->category()->value,
                    'subjectId' => $record->subjectId(),
                    'title' => $record->title(),
                    'content' => $record->content(),
                    'occurredAt' => $record->occurredAt(),
                ];
            }
        }

        if ($selectedStudent instanceof Student) {
            $db = $entityManager->getConnection();
            foreach ($allowedAssignments[$groupId] ?? [] as $assignment) {
                $context = ['tenant' => $tenant->id()->toRfc4122(), 'author' => $user->id()->toRfc4122(),
                    'assignment' => $assignment->id()->toRfc4122()];
                foreach (AcademicCircuit::records($db, $context) as $row) {
                    if (!in_array($row['scope'], ['individual','selected'], true)) {
                        continue; // A group-only action must not become an individual history item.
                    }
                    $enrollmentIds = AcademicCircuit::participants($db, (string) $row['id']);
                    foreach ($enrollments as $enrollment) {
                        if ($enrollment->student()->id()->equals($selectedStudent->id())
                            && in_array($enrollment->id()->toRfc4122(), $enrollmentIds, true)) {
                            $academicRecords[] = $row + ['assignment' => $context['assignment']];
                            break;
                        }
                    }
                }
            }
            usort($academicRecords, static fn(array $a, array $b): int => strcmp($b['created_at'], $a['created_at']) ?: strcmp($b['id'], $a['id']));
        }

        $response = $this->render('pedagogical_history/index.html.twig', [
            'groups' => array_map(static fn(AcademicGroup $g): array => [
                'id' => $g->id()->toRfc4122(), 'name' => $g->name(), 'code' => $g->code(),
            ], $groups),
            'students' => array_map(static fn(Student $s): array => [
                'id' => $s->id()->toRfc4122(),
                'name' => $s->fullName(),
                'code' => $s->institutionalCode(),
            ], $students),
            'selectedGroupId' => $selectedGroup?->id()->toRfc4122(),
            'selectedStudentId' => $selectedStudent?->id()->toRfc4122(),
            'selectedStudentName' => $selectedStudent?->fullName(),
            'selectedStudentCode' => $selectedStudent?->institutionalCode(),
            'records' => $records,
            'academicRecords' => $academicRecords,
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        return $response;
    }
}
