<?php

declare(strict_types=1);

namespace App\Controller;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Subject;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\SubjectArea;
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

#[Route('/subjects')]
final class SubjectController extends AbstractController
{
    #[Route('', name: 'app_subjects', methods: ['GET'])]
    public function index(EntityManagerInterface $em): Response
    {
        $tenant = $this->user()->tenant();
        $subjects = $em->getRepository(Subject::class)->findBy(['tenant' => $tenant], ['name' => 'ASC']);
        $areas = $em->getRepository(SubjectArea::class)->findBy(['tenant' => $tenant], ['name' => 'ASC']);
        $assignmentCounts = [];
        foreach ($subjects as $s) {
            $assignmentCounts[(string) $s->id()] = $em->getRepository(TeachingAssignment::class)->count(['tenant' => $tenant,'subject' => $s]);
        }
        return $this->render('subject/index.html.twig', compact('subjects', 'areas', 'assignmentCounts'));
    }

    #[Route('', name: 'app_subject_create', methods: ['POST'])]
    public function create(Request $r, EntityManagerInterface $em): Response
    {
        $tenant = $this->user()->tenant();
        if (!$this->isCsrfTokenValid('subject_create', (string) $r->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }
        try {
            $area = $this->area($em, $tenant, trim((string) $r->request->get('subject_area_id')), true);
            $subject = new Subject($tenant, $area, trim((string) $r->request->get('code')), trim((string) $r->request->get('name')));
            if (!$r->request->has('active')) {
                $subject->deactivate();
            }
            $em->persist($subject);
            $em->flush();
            $this->addFlash('success', 'La asignatura fue creada correctamente.');
        } catch (\InvalidArgumentException|UniqueConstraintViolationException $e) {
            $this->addFlash('error', $e instanceof UniqueConstraintViolationException ? 'Ya existe una asignatura con ese código o nombre en el área seleccionada.' : $e->getMessage());
        }
        return $this->redirectToRoute('app_subjects');
    }

    #[Route('/{id}/edit', name: 'app_subject_edit', methods: ['GET'])]
    public function edit(string $id, EntityManagerInterface $em): Response
    {
        $tenant = $this->user()->tenant();
        return $this->render('subject/edit.html.twig', [
            'subject' => $this->subject($em, $tenant, $id),
            'areas' => $em->getRepository(SubjectArea::class)->findBy(['tenant' => $tenant], ['name' => 'ASC']),
        ]);
    }

    #[Route('/{id}', name: 'app_subject_update', methods: ['POST'])]
    public function update(string $id, Request $r, EntityManagerInterface $em): Response
    {
        $tenant = $this->user()->tenant();
        $subject = $this->subject($em, $tenant, $id);
        if (!$this->isCsrfTokenValid('subject_update_' . $subject->id(), (string) $r->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }
        try {
            $area = $this->area($em, $tenant, trim((string) $r->request->get('subject_area_id')), true);
            $subject->changeSubjectArea($area);
            $subject->changeCode(trim((string) $r->request->get('code')));
            $subject->rename(trim((string) $r->request->get('name')));
            $r->request->has('active') ? $subject->activate() : $subject->deactivate();
            $em->flush();
            $this->addFlash('success', 'La asignatura fue actualizada.');
            return $this->redirectToRoute('app_subjects');
        } catch (\InvalidArgumentException|UniqueConstraintViolationException $e) {
            $this->addFlash('error', $e instanceof UniqueConstraintViolationException ? 'Ya existe una asignatura con ese código o nombre en el área seleccionada.' : $e->getMessage());
            return $this->render('subject/edit.html.twig', ['subject' => $subject,'areas' => $em->getRepository(SubjectArea::class)->findBy(['tenant' => $tenant], ['name' => 'ASC'])], new Response(status: 422));
        }
    }

    #[Route('/{id}/delete', name: 'app_subject_delete', methods: ['POST'])]
    public function delete(string $id, Request $r, EntityManagerInterface $em): Response
    {
        $tenant = $this->user()->tenant();
        $subject = $this->subject($em, $tenant, $id);
        if (!$this->isCsrfTokenValid('subject_delete_' . $subject->id(), (string) $r->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }
        $count = $em->getRepository(TeachingAssignment::class)->count(['tenant' => $tenant,'subject' => $subject]);
        if ($count > 0) {
            $this->addFlash('error', 'No se puede eliminar una asignatura con asignaciones docentes. Puede desactivarla.');
            return $this->redirectToRoute('app_subjects');
        }
        $em->remove($subject);
        $em->flush();
        $this->addFlash('success', 'La asignatura fue eliminada.');
        return $this->redirectToRoute('app_subjects');
    }

    private function user(): User
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $u = $this->getUser();
        if (!$u instanceof User) {
            throw $this->createAccessDeniedException('Usuario institucional autenticado inválido.');
        }
        return $u;
    }

    private function subject(EntityManagerInterface $em, Tenant $tenant, string $id): Subject
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            throw $this->createNotFoundException('Asignatura no encontrada.');
        }
        $s = $em->getRepository(Subject::class)->find($uuid);
        if (!$s instanceof Subject || !$s->tenant()->id()->equals($tenant->id())) {
            throw $this->createNotFoundException('Asignatura no encontrada.');
        }
        return $s;
    }

    private function area(EntityManagerInterface $em, Tenant $tenant, string $id, bool $active): SubjectArea
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            throw new \InvalidArgumentException('Seleccione un área válida.');
        }
        $a = $em->getRepository(SubjectArea::class)->find($uuid);
        if (!$a instanceof SubjectArea || !$a->tenant()->id()->equals($tenant->id())) {
            throw new \InvalidArgumentException('El área seleccionada no pertenece a la institución.');
        }
        if ($active && !$a->isActive()) {
            throw new \InvalidArgumentException('El área seleccionada no está activa.');
        }
        return $a;
    }
}
