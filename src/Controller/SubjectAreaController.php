<?php

declare(strict_types=1);

namespace App\Controller;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\CurriculumAreaApplicability;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Subject;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\SubjectArea;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\Evidence;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

#[Route('/subject-areas')]
final class SubjectAreaController extends AbstractController
{
    #[Route('', name: 'app_subject_areas', methods: ['GET'])]
    public function index(EntityManagerInterface $em): Response
    {
        $tenant = $this->user()->tenant();
        $areas = $em->getRepository(SubjectArea::class)->findBy(['tenant' => $tenant], ['name' => 'ASC']);
        $subjectCounts = [];
        $applicabilityCounts = [];
        $evidenceCounts = [];
        foreach ($areas as $area) {
            $k = (string) $area->id();
            $subjectCounts[$k] = $em->getRepository(Subject::class)->count(['tenant' => $tenant,'subjectArea' => $area]);
            $applicabilityCounts[$k] = $em->getRepository(CurriculumAreaApplicability::class)->count(['tenant' => $tenant,'subjectArea' => $area]);
            $evidenceCounts[$k] = $em->getRepository(Evidence::class)->count(['tenant' => $tenant,'area' => $area]);
        }
        return $this->render('subject_area/index.html.twig', compact('areas', 'subjectCounts', 'applicabilityCounts', 'evidenceCounts'));
    }

    #[Route('', name: 'app_subject_area_create', methods: ['POST'])]
    public function create(Request $r, EntityManagerInterface $em): Response
    {
        $tenant = $this->user()->tenant();
        if (!$this->isCsrfTokenValid('subject_area_create', (string) $r->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }
        try {
            $area = new SubjectArea($tenant, trim((string) $r->request->get('code')), trim((string) $r->request->get('name')));
            if (!$r->request->has('active')) {
                $area->deactivate();
            }
            $em->persist($area);
            $em->flush();
            $this->addFlash('success', 'El área fue creada correctamente.');
        } catch (\InvalidArgumentException|UniqueConstraintViolationException $e) {
            $this->addFlash('error', $e instanceof UniqueConstraintViolationException ? 'Ya existe un área con ese código o nombre.' : $e->getMessage());
        }
        return $this->redirectToRoute('app_subject_areas');
    }

    #[Route('/{id}/edit', name: 'app_subject_area_edit', methods: ['GET'])]
    public function edit(string $id, EntityManagerInterface $em): Response
    {
        return $this->render('subject_area/edit.html.twig', ['area' => $this->area($em, $this->user()->tenant(), $id)]);
    }

    #[Route('/{id}', name: 'app_subject_area_update', methods: ['POST'])]
    public function update(string $id, Request $r, EntityManagerInterface $em): Response
    {
        $area = $this->area($em, $this->user()->tenant(), $id);
        if (!$this->isCsrfTokenValid('subject_area_update_' . $area->id(), (string) $r->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }
        try {
            $area->changeCode(trim((string) $r->request->get('code')));
            $area->rename(trim((string) $r->request->get('name')));
            $r->request->has('active') ? $area->activate() : $area->deactivate();
            $em->flush();
            $this->addFlash('success', 'El área fue actualizada.');
            return $this->redirectToRoute('app_subject_areas');
        } catch (\InvalidArgumentException|UniqueConstraintViolationException $e) {
            $this->addFlash('error', $e instanceof UniqueConstraintViolationException ? 'Ya existe un área con ese código o nombre.' : $e->getMessage());
            return $this->render('subject_area/edit.html.twig', ['area' => $area], new Response(status: 422));
        }
    }

    #[Route('/{id}/delete', name: 'app_subject_area_delete', methods: ['POST'])]
    public function delete(string $id, Request $r, EntityManagerInterface $em): Response
    {
        $tenant = $this->user()->tenant();
        $area = $this->area($em, $tenant, $id);
        if (!$this->isCsrfTokenValid('subject_area_delete_' . $area->id(), (string) $r->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }
        $sc = $em->getRepository(Subject::class)->count(['tenant' => $tenant,'subjectArea' => $area]);
        $ac = $em->getRepository(CurriculumAreaApplicability::class)->count(['tenant' => $tenant,'subjectArea' => $area]);
        $ec = $em->getRepository(Evidence::class)->count(['tenant' => $tenant,'area' => $area]);
        if ($sc > 0 || $ac > 0 || $ec > 0) {
            $this->addFlash('error', 'No se puede eliminar un área con asignaturas, aplicabilidades o evidencias asociadas. Puede desactivarla.');
            return $this->redirectToRoute('app_subject_areas');
        }
        $em->remove($area);
        $em->flush();
        $this->addFlash('success', 'El área fue eliminada.');
        return $this->redirectToRoute('app_subject_areas');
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

    private function area(EntityManagerInterface $em, Tenant $tenant, string $id): SubjectArea
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            throw $this->createNotFoundException('Área no encontrada.');
        }
        $area = $em->getRepository(SubjectArea::class)->find($uuid);
        if (!$area instanceof SubjectArea || !$area->tenant()->id()->equals($tenant->id())) {
            throw $this->createNotFoundException('Área no encontrada.');
        }
        return $area;
    }
}
