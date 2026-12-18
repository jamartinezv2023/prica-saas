<?php

declare(strict_types=1);

namespace App\Controller;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGroup;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Subject;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\TeachingAssignment;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

#[Route('/teaching-assignments')]
final class TeachingAssignmentController extends AbstractController
{
    #[Route('', name: 'app_teaching_assignments', methods: ['GET'])]
    public function index(EntityManagerInterface $em): Response
    {
        $user = $this->user();
        $admin = $this->isGranted('ROLE_ADMIN');
        if (!$admin && !$this->isGranted('ROLE_TEACHER')) {
            throw $this->createAccessDeniedException();
        }
        $criteria = ['tenant' => $user->tenant()];
        if (!$admin) {
            $criteria['teacher'] = $user;
        }

        return $this->render('teaching_assignment/index.html.twig', [
            'admin' => $admin,
            'assignments' => $em->getRepository(TeachingAssignment::class)->findBy(
                $criteria,
                ['startsOn' => 'DESC']
            ),
        ]);
    }

    #[Route('/new', name: 'app_teaching_assignment_new', methods: ['GET', 'POST'])]
    public function create(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $tenant = $this->user()->tenant();

        if ($request->isMethod('POST')) {
            $this->assertCsrf($request, 'teaching_assignment_create');

            try {
                $teacher = $this->ownedUser(
                    (string) $request->request->get('teacher_id'),
                    $em,
                    $tenant
                );
                $subject = $this->ownedSubject(
                    (string) $request->request->get('subject_id'),
                    $em,
                    $tenant
                );
                $group = $this->ownedGroup(
                    (string) $request->request->get('academic_group_id'),
                    $em,
                    $tenant
                );

                $assignment = new TeachingAssignment(
                    $tenant,
                    $teacher,
                    $subject,
                    $group,
                    $this->date($request->request->get('starts_on')),
                    $this->date($request->request->get('ends_on'))
                );

                $em->persist($assignment);
                $em->flush();

                $this->addFlash('success', 'La asignación docente fue creada correctamente.');

                return $this->redirectToRoute('app_teaching_assignments');
            } catch (UniqueConstraintViolationException) {
                $this->addFlash('error', 'Esta asignación docente ya existe.');
                return $this->redirectToRoute('app_teaching_assignments');
            } catch (\InvalidArgumentException|\DomainException|\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
                $this->addFlash('error', 'No se pudo guardar la asignación. Revise las fechas y el contexto académico.');
            }
        }

        return $this->render('teaching_assignment/form.html.twig', [
            'teachers' => $em->getRepository(User::class)->findBy(
                ['tenant' => $tenant, 'status' => User::STATUS_ACTIVE],
                ['email' => 'ASC']
            ),
            'subjects' => array_filter($em->getRepository(Subject::class)->findBy(
                ['tenant' => $tenant, 'active' => true],
                ['name' => 'ASC']
            ), static fn(Subject $subject): bool => $subject->subjectArea()->isActive()),
            'groups' => array_filter($em->getRepository(AcademicGroup::class)->findBy(
                ['tenant' => $tenant, 'active' => true],
                ['name' => 'ASC']
            ), static fn(AcademicGroup $group): bool => $group->academicGrade()->isActive() && $group->schoolShift()->isActive() && $group->campus()->isActive()),
        ]);
    }

    #[Route('/{id}/edit', name: 'app_teaching_assignment_edit', methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $tenant = $this->user()->tenant();
        $assignment = $this->ownedAssignment($id, $em, $tenant);

        if ($request->isMethod('POST')) {
            $this->assertCsrf(
                $request,
                'teaching_assignment_edit_' . $assignment->id()->toRfc4122()
            );

            try {
                $assignment->changeDates(
                    $this->date($request->request->get('starts_on')),
                    $this->date($request->request->get('ends_on'))
                );

                if ($request->request->has('active')) {
                    $assignment->activate();
                } else {
                    $assignment->deactivate();
                }

                $em->flush();
                $this->addFlash('success', 'La asignación docente fue actualizada.');

                return $this->redirectToRoute('app_teaching_assignments');
            } catch (\InvalidArgumentException|\DomainException|\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
                $this->addFlash('error', 'No se pudo guardar la asignación. Revise las fechas y el contexto académico.');
            }
        }

        return $this->render('teaching_assignment/form.html.twig', [
            'assignment' => $assignment,
            'teachers' => [],
            'subjects' => [],
            'groups' => [],
        ]);
    }

    #[Route('/{id}/status', name: 'app_teaching_assignment_status', methods: ['POST'])]
    public function status(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $tenant = $this->user()->tenant();
        $assignment = $this->ownedAssignment($id, $em, $tenant);
        $this->assertCsrf(
            $request,
            'teaching_assignment_status_' . $assignment->id()->toRfc4122()
        );

        if ('activate' === (string) $request->request->get('action')) {
            $assignment->activate();
            $message = 'La asignación docente fue activada.';
        } elseif ('deactivate' === $request->request->getString('action')) {
            $assignment->deactivate();
            $message = 'La asignación docente fue desactivada conservando su historia.';
        } else {
            return new Response('Acción desconocida.', 400);
        }

        $em->flush();
        $this->addFlash('success', $message);

        return $this->redirectToRoute('app_teaching_assignments');
    }

    private function user(): User
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $user = $this->getUser();

        if (!$user instanceof User || $user->status() !== User::STATUS_ACTIVE) {
            throw $this->createAccessDeniedException('Usuario institucional autenticado inválido.');
        }

        return $user;
    }

    private function ownedUser(string $id, EntityManagerInterface $em, Tenant $tenant): User
    {
        $entity = $em->getRepository(User::class)->findOneBy([
            'id' => $this->uuid($id, 'Docente'),
            'tenant' => $tenant,
        ]);
        if (!$entity instanceof User || $entity->status() !== User::STATUS_ACTIVE) {
            throw $this->createNotFoundException('Docente no encontrado.');
        }

        return $entity;
    }

    private function ownedSubject(string $id, EntityManagerInterface $em, Tenant $tenant): Subject
    {
        $entity = $em->getRepository(Subject::class)->findOneBy([
            'id' => $this->uuid($id, 'Asignatura'),
            'tenant' => $tenant,
        ]);
        if (!$entity instanceof Subject || !$entity->isActive() || !$entity->subjectArea()->isActive()) {
            throw $this->createNotFoundException('Asignatura no encontrada.');
        }

        return $entity;
    }

    private function ownedGroup(string $id, EntityManagerInterface $em, Tenant $tenant): AcademicGroup
    {
        $entity = $em->getRepository(AcademicGroup::class)->findOneBy([
            'id' => $this->uuid($id, 'Grupo'),
            'tenant' => $tenant,
        ]);
        if (!$entity instanceof AcademicGroup || !$entity->isActive() || !$entity->academicGrade()->isActive() || !$entity->schoolShift()->isActive() || !$entity->campus()->isActive()) {
            throw $this->createNotFoundException('Grupo no encontrado.');
        }

        return $entity;
    }

    private function ownedAssignment(
        string $id,
        EntityManagerInterface $em,
        Tenant $tenant
    ): TeachingAssignment {
        $entity = $em->getRepository(TeachingAssignment::class)->findOneBy([
            'id' => $this->uuid($id, 'Asignación'),
            'tenant' => $tenant,
        ]);
        if (!$entity instanceof TeachingAssignment) {
            throw $this->createNotFoundException('Asignación docente no encontrada.');
        }

        return $entity;
    }

    private function uuid(string $id, string $label): Uuid
    {
        try {
            return Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            throw $this->createNotFoundException($label . ' no encontrado.');
        }
    }

    private function date(mixed $value): ?\DateTimeImmutable
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new \InvalidArgumentException('Fecha inválida. Use AAAA-MM-DD.');
        }
        return $date;
    }

    private function assertCsrf(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }
    }
}
