<?php

declare(strict_types=1);

namespace App\Controller;

use App\Academic\Application\Security\TeacherAssignmentAccessPolicy;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Enrollment;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\TeachingAssignment;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class GidWorkspaceController extends AbstractController
{
    #[Route('/gid', name: 'app_gid_workspace', methods: ['GET', 'POST'])]
    public function index(EntityManagerInterface $em, Request $request, TeacherAssignmentAccessPolicy $policy): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $user = $this->getUser();
        if (!$user instanceof User || $user->status() !== User::STATUS_ACTIVE) {
            throw $this->createAccessDeniedException();
        }
        if (!$this->isGranted('ROLE_TEACHER')) {
            if ($request->isMethod('POST')) {
                throw $this->createAccessDeniedException();
            }
            return $this->redirectToRoute('app_gid_access');
        }
        $today = new \DateTimeImmutable('today');
        $tenant = $user->tenant();
        // UUIDs are stored as BINARY(16); bind identifiers with their DBAL type.
        /** @var list<TeachingAssignment> $assignments */
        $assignments = $em->createQueryBuilder()->select('a', 'g', 's', 'y')
            ->from(TeachingAssignment::class, 'a')
            ->join('a.academicGroup', 'g')->join('a.subject', 's')->join('g.academicYear', 'y')
            ->where('a.tenant = :tenant AND a.teacher = :teacher AND a.active = true')
            ->andWhere('g.tenant = :tenant AND s.tenant = :tenant AND y.tenant = :tenant')
            ->andWhere('g.active = true AND s.active = true AND y.status = :active')
            ->andWhere('(a.startsOn IS NULL OR a.startsOn <= :today) AND (a.endsOn IS NULL OR a.endsOn >= :today)')
            ->andWhere('(y.startsOn IS NULL OR y.startsOn <= :today) AND (y.endsOn IS NULL OR y.endsOn >= :today)')
            ->setParameter('tenant', $tenant->id(), 'uuid')->setParameter('teacher', $user->id(), 'uuid')
            ->setParameter('active', 'ACTIVE')->setParameter('today', $today, 'date_immutable')
            ->orderBy('g.code', 'ASC')->addOrderBy('s.name', 'ASC')->getQuery()->getResult();
        $selected = $request->request->getString('assignment');
        $search = trim($request->request->getString('q'));
        if ($request->isMethod('POST') && !$this->isCsrfTokenValid('gid_filter', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        if (mb_strlen($search) > 120) {
            throw $this->createNotFoundException();
        }
        $groups = [];
        $students = [];
        $rows = [];
        $options = [];
        foreach ($assignments as $assignment) {
            $group = $assignment->academicGroup();
            if (!$policy->allows($user, $group, $assignment, $today)) {
                continue;
            }
            $key = $group->id()->toRfc4122();
            if (!isset($groups[$key])) {
                /** @var list<Enrollment> $enrollments */
                $enrollments = $em->createQueryBuilder()->select('e', 'st')
                    ->from(Enrollment::class, 'e')->join('e.student', 'st')
                    ->where('e.tenant = :tenant AND st.tenant = :tenant AND e.academicGroup = :group')
                    ->andWhere('e.status = :active AND st.active = true AND e.enrolledOn <= :today')
                    ->setParameter('tenant', $tenant->id(), 'uuid')->setParameter('group', $group->id(), 'uuid')
                    ->setParameter('active', Enrollment::STATUS_ACTIVE)->setParameter('today', $today, 'date_immutable')
                    ->orderBy('st.lastNames', 'ASC')->addOrderBy('st.firstNames', 'ASC')->getQuery()->getResult();
                $groups[$key] = [];
                foreach ($enrollments as $enrollment) {
                    $student = $enrollment->student();
                    $students[$student->id()->toRfc4122()] = true;
                    $groups[$key][$student->id()->toRfc4122()] = ['id' => $student->id()->toRfc4122(), 'name' => $student->fullName()];
                }
            }
            $id = $assignment->id()->toRfc4122();
            $options[$id] = $group->campus()->institution()->legalName() . ' · ' . $group->campus()->name() . ' · ' . $group->schoolShift()->name() . ' · ' . $group->code() . ' · ' . $assignment->subject()->name() . ' · ' . $group->academicYear()->year();
            if ($selected !== '' && $selected !== $id) {
                continue;
            }
            $names = array_values(array_filter($groups[$key], static fn(array $student): bool => $search === '' || mb_stripos($student['name'], $search) !== false));
            $rows[] = ['assignment' => $id, 'group' => $group->code(), 'institution' => $group->campus()->institution()->legalName(), 'campus' => $group->campus()->name(), 'shift' => $group->schoolShift()->name(), 'grade' => $group->academicGrade()->name(), 'subject' => $assignment->subject()->name(), 'year' => $group->academicYear()->year(), 'students' => $names];
        }
        if ($selected !== '' && !isset($options[$selected])) {
            throw $this->createNotFoundException();
        }
        $detail = $request->request->getString('student');
        if ($detail !== '') {
            if ($selected === '') {
                throw $this->createNotFoundException();
            }
            foreach ($rows as $row) {
                foreach ($row['students'] as $student) {
                    if ($student['id'] === $detail) {
                        $response = $this->render('gid/student.html.twig', ['student' => $student, 'context' => $row]);
                        $response->headers->set('Cache-Control', 'private, no-store');
                        $response->headers->set('Referrer-Policy', 'no-referrer');
                        return $response;
                    }
                }
            }
            throw $this->createNotFoundException();
        }
        $response = $this->render('gid/workspace.html.twig', ['gid_rows' => $rows, 'gid_options' => $options, 'gid_selected' => $selected, 'gid_search' => $search, 'gid_group_count' => count($groups), 'gid_student_count' => count($students)]);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        return $response;
    }
}
