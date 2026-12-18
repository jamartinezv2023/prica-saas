<?php

declare(strict_types=1);

namespace App\Controller;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGroup;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Enrollment;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Student;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

#[Route('/enrollments')]
final class EnrollmentController extends AbstractController
{
    #[Route('', name: 'app_enrollments', methods: ['GET'])]
    public function index(Request $request, EntityManagerInterface $em): Response
    {
        $tenant = $this->user()->tenant();
        $groupId = trim((string) $request->query->get('group_id'));
        $status = trim((string) $request->query->get('status'));

        $criteria = ['tenant' => $tenant];
        if ('' !== $status) {
            $criteria['status'] = $status;
        }

        $selectedGroup = null;
        if ('' !== $groupId) {
            $selectedGroup = $this->ownedGroup($groupId, $em, $tenant);
            $criteria['academicGroup'] = $selectedGroup;
        }

        return $this->render('enrollment/index.html.twig', [
            'enrollments' => $em->getRepository(Enrollment::class)->findBy(
                $criteria,
                ['enrolledOn' => 'DESC']
            ),
            'groups' => $em->getRepository(AcademicGroup::class)->findBy(
                ['tenant' => $tenant, 'active' => true],
                ['name' => 'ASC']
            ),
            'selectedGroup' => $selectedGroup,
            'statusFilter' => $status,
        ]);
    }

    #[Route('/new', name: 'app_enrollment_new', methods: ['GET', 'POST'])]
    public function create(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $tenant = $this->user()->tenant();

        if ($request->isMethod('POST')) {
            $this->assertCsrf($request, 'enrollment_create');

            try {
                $student = $this->ownedStudent(
                    (string) $request->request->get('student_id'),
                    $em,
                    $tenant
                );
                $group = $this->ownedGroup(
                    (string) $request->request->get('academic_group_id'),
                    $em,
                    $tenant
                );

                if (!$student->isActive() || !$group->isActive()) {
                    throw new \InvalidArgumentException(
                        'La matrícula requiere estudiante y grupo activos.'
                    );
                }

                $dateText = trim((string) $request->request->get('enrolled_on'));
                $date = '' === $dateText ? null : new \DateTimeImmutable($dateText);

                $enrollment = new Enrollment($tenant, $student, $group, $date);
                $em->persist($enrollment);
                $em->flush();

                $this->addFlash('success', 'La matrícula fue registrada correctamente.');

                return $this->redirectToRoute('app_enrollments');
            } catch (UniqueConstraintViolationException) {
                $this->addFlash('error', 'El estudiante ya está vinculado a ese grupo.');
            } catch (\Exception $exception) {
                $this->addFlash('error', $exception->getMessage());
            }
        }

        return $this->render('enrollment/form.html.twig', [
            'students' => $em->getRepository(Student::class)->findBy(
                ['tenant' => $tenant, 'active' => true],
                ['lastNames' => 'ASC', 'firstNames' => 'ASC']
            ),
            'groups' => $em->getRepository(AcademicGroup::class)->findBy(
                ['tenant' => $tenant, 'active' => true],
                ['name' => 'ASC']
            ),
        ]);
    }

    #[Route('/{id}/status', name: 'app_enrollment_status', methods: ['POST'])]
    public function status(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $tenant = $this->user()->tenant();
        $enrollment = $this->ownedEnrollment($id, $em, $tenant);
        $this->assertCsrf($request, 'enrollment_status_' . $enrollment->id()->toRfc4122());

        if ('activate' === (string) $request->request->get('action')) {
            if (!$enrollment->student()->isActive() || !$enrollment->academicGroup()->isActive()) {
                $this->addFlash('error', 'No se puede reactivar: estudiante o grupo está inactivo.');

                return $this->redirectToRoute('app_enrollments');
            }
            $enrollment->activate();
            $message = 'La matrícula fue reactivada.';
        } else {
            $enrollment->withdraw();
            $message = 'La matrícula fue retirada conservando su trazabilidad.';
        }

        $em->flush();
        $this->addFlash('success', $message);

        return $this->redirectToRoute('app_enrollments');
    }

    private function user(): User
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException('Usuario institucional autenticado inválido.');
        }

        return $user;
    }

    private function ownedStudent(string $id, EntityManagerInterface $em, Tenant $tenant): Student
    {
        $student = $em->getRepository(Student::class)->findOneBy([
            'id' => $this->uuid($id, 'Estudiante'),
            'tenant' => $tenant,
        ]);

        if (!$student instanceof Student) {
            throw $this->createNotFoundException('Estudiante no encontrado.');
        }

        return $student;
    }

    private function ownedGroup(string $id, EntityManagerInterface $em, Tenant $tenant): AcademicGroup
    {
        $group = $em->getRepository(AcademicGroup::class)->findOneBy([
            'id' => $this->uuid($id, 'Grupo'),
            'tenant' => $tenant,
        ]);

        if (!$group instanceof AcademicGroup) {
            throw $this->createNotFoundException('Grupo no encontrado.');
        }

        return $group;
    }

    private function ownedEnrollment(string $id, EntityManagerInterface $em, Tenant $tenant): Enrollment
    {
        $enrollment = $em->getRepository(Enrollment::class)->findOneBy([
            'id' => $this->uuid($id, 'Matrícula'),
            'tenant' => $tenant,
        ]);

        if (!$enrollment instanceof Enrollment) {
            throw $this->createNotFoundException('Matrícula no encontrada.');
        }

        return $enrollment;
    }

    private function uuid(string $id, string $label): Uuid
    {
        try {
            return Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            throw $this->createNotFoundException($label . ' no encontrado.');
        }
    }

    private function assertCsrf(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }
    }
}
