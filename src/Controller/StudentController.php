<?php

declare(strict_types=1);

namespace App\Controller;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Enrollment;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Student;
use App\Identity\Domain\ValueObject\PersonDocumentType;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use App\Tracking\Application\Query\PedagogicalHistory;
use App\Tracking\Application\Query\StudentTrackingHistory;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

#[Route('/students')]
final class StudentController extends AbstractController
{
    public function __construct(
        private readonly PedagogicalHistory $pedagogicalHistory,
        private readonly StudentTrackingHistory $studentTrackingHistory,
    ) {
    }

    #[Route('', name: 'app_students', methods: ['GET'])]
    public function index(Request $request, EntityManagerInterface $em): Response
    {
        $tenant = $this->user()->tenant();
        $active = $request->query->get('active');

        $criteria = ['tenant' => $tenant];
        if ('1' === $active || '0' === $active) {
            $criteria['active'] = '1' === $active;
        }

        $students = $em->getRepository(Student::class)->findBy(
            $criteria,
            ['lastNames' => 'ASC', 'firstNames' => 'ASC']
        );

        $enrollmentCounts = [];
        foreach ($students as $student) {
            $enrollmentCounts[$student->id()->toRfc4122()] = $em
                ->getRepository(Enrollment::class)
                ->count(['tenant' => $tenant, 'student' => $student]);
        }

        return $this->render('student/index.html.twig', [
            'students' => $students,
            'enrollmentCounts' => $enrollmentCounts,
            'activeFilter' => $active,
        ]);
    }

    #[Route('/new', name: 'app_student_new', methods: ['GET', 'POST'])]
    public function create(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $tenant = $this->user()->tenant();

        if ($request->isMethod('POST')) {
            $this->assertCsrf($request, 'student_create');

            try {
                $student = new Student(
                    $tenant,
                    (string) $request->request->get('institutional_code'),
                    (string) $request->request->get('first_names'),
                    (string) $request->request->get('last_names'),
                    $this->documentType($request->request->get('document_type')),
                    $this->nullable($request->request->get('document_number')),
                    $this->nullable($request->request->get('email'))
                );
                $em->persist($student);
                $em->flush();

                $this->addFlash('success', 'El estudiante fue creado correctamente.');

                return $this->redirectToRoute('app_student_show', [
                    'id' => $student->id()->toRfc4122(),
                ]);
            } catch (UniqueConstraintViolationException) {
                $this->addFlash('error', 'El código institucional o documento ya existe para este tenant.');
            } catch (\InvalidArgumentException $exception) {
                $this->addFlash('error', $exception->getMessage());
            }
        }

        return $this->render('student/form.html.twig', [
            'student' => null,
            'formMode' => 'create',
            'documentTypes' => PersonDocumentType::choices(),
        ]);
    }

    #[Route('/{id}', name: 'app_student_show', methods: ['GET'])]
    public function show(string $id, EntityManagerInterface $em): Response
    {
        $tenant = $this->user()->tenant();
        $student = $this->ownedStudent($id, $em, $tenant);

        $enrollments = $em->getRepository(Enrollment::class)->findBy(
            ['tenant' => $tenant, 'student' => $student],
            ['enrolledOn' => 'DESC']
        );

        $tenantId = $tenant->id()->toRfc4122();
        $studentId = $student->id()->toRfc4122();

        $trackingHistory = ($this->studentTrackingHistory)(
            $tenantId,
            $studentId
        );

        $pedagogicalHistory = ($this->pedagogicalHistory)(
            $tenantId,
            $studentId
        );

        return $this->render('student/show.html.twig', [
            'student' => $student,
            'enrollments' => $enrollments,
            'trackingHistory' => $trackingHistory,
            'pedagogicalHistory' => $pedagogicalHistory,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_student_edit', methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $tenant = $this->user()->tenant();
        $student = $this->ownedStudent($id, $em, $tenant);

        if ($request->isMethod('POST')) {
            $this->assertCsrf($request, 'student_edit_' . $student->id()->toRfc4122());

            try {
                $student->updateProfile(
                    (string) $request->request->get('first_names'),
                    (string) $request->request->get('last_names'),
                    $this->documentType($request->request->get('document_type')),
                    $this->nullable($request->request->get('document_number')),
                    $this->nullable($request->request->get('email'))
                );

                $em->flush();
                $this->addFlash('success', 'El estudiante fue actualizado correctamente.');

                return $this->redirectToRoute('app_student_show', [
                    'id' => $student->id()->toRfc4122(),
                ]);
            } catch (UniqueConstraintViolationException) {
                $this->addFlash('error', 'El documento ya existe para este tenant.');
            } catch (\InvalidArgumentException $exception) {
                $this->addFlash('error', $exception->getMessage());
            }
        }

        return $this->render('student/form.html.twig', [
            'student' => $student,
            'formMode' => 'edit',
            'documentTypes' => PersonDocumentType::choices(),
        ]);
    }

    #[Route('/{id}/status', name: 'app_student_status', methods: ['POST'])]
    public function status(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $tenant = $this->user()->tenant();
        $student = $this->ownedStudent($id, $em, $tenant);
        $this->assertCsrf($request, 'student_status_' . $student->id()->toRfc4122());

        $action = (string) $request->request->get('action');

        if (!in_array($action, ['activate', 'deactivate'], true)) {
            throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException(
                'Acción de estado no válida.'
            );
        }

        if ('activate' === $action) {
            $student->activate();
            $message = 'El estudiante fue activado.';
        } else {
            $activeEnrollmentCount = $em->getRepository(Enrollment::class)->count([
                'tenant' => $tenant,
                'student' => $student,
                'status' => Enrollment::STATUS_ACTIVE,
            ]);

            if ($activeEnrollmentCount > 0) {
                $this->addFlash(
                    'error',
                    'No se puede desactivar un estudiante con matrícula activa. Retire primero la matrícula.'
                );

                return $this->redirectToRoute('app_student_show', ['id' => $id]);
            }

            $student->deactivate();
            $message = 'El estudiante fue desactivado conservando su historia.';
        }

        $em->flush();
        $this->addFlash('success', $message);

        return $this->redirectToRoute('app_student_show', ['id' => $id]);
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
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            throw $this->createNotFoundException('Estudiante no encontrado.');
        }

        $student = $em->getRepository(Student::class)->findOneBy([
            'id' => $uuid,
            'tenant' => $tenant,
        ]);

        if (!$student instanceof Student) {
            throw $this->createNotFoundException('Estudiante no encontrado.');
        }

        return $student;
    }

    private function assertCsrf(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }
    }

    private function documentType(mixed $value): ?string
    {
        $value = $this->nullable($value);
        if (null === $value) {
            return null;
        }

        $type = PersonDocumentType::tryFrom($value);
        if (!$type instanceof PersonDocumentType) {
            throw new \InvalidArgumentException('El tipo de documento no es válido.');
        }

        return $type->value;
    }

    private function nullable(mixed $value): ?string
    {
        $value = trim((string) $value);

        return '' === $value ? null : $value;
    }
}
