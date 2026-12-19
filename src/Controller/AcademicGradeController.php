<?php

declare(strict_types=1);

namespace App\Controller;

use App\Academic\Domain\ValueObject\EducationStage;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGrade;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGroup;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

#[Route('/academic-grades')]
final class AcademicGradeController extends AbstractController
{
    #[Route('', name: 'app_academic_grades', methods: ['GET'])]
    public function index(EntityManagerInterface $em): Response
    {
        $tenant = $this->user()->tenant();
        $grades = $em->getRepository(AcademicGrade::class)
            ->findBy(['tenant' => $tenant], ['sortOrder' => 'ASC','code' => 'ASC']);
        $counts = [];
        foreach ($grades as $grade) {
            $counts[(string) $grade->id()] = $em->getRepository(AcademicGroup::class)
                ->count(['tenant' => $tenant,'academicGrade' => $grade]);
        }
        return $this->render('academic_grade/index.html.twig', [
            'grades' => $grades,'groupCounts' => $counts,'educationStages' => $this->stages(),
        ]);
    }

    #[Route('', name: 'app_academic_grade_create', methods: ['POST'])]
    public function create(Request $r, EntityManagerInterface $em): Response
    {
        $tenant = $this->user()->tenant();
        if (!$this->isCsrfTokenValid('academic_grade_create', (string) $r->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }
        try {
            $grade = new AcademicGrade(
                $tenant,
                trim((string) $r->request->get('code')),
                trim((string) $r->request->get('name')),
                EducationStage::from(trim((string) $r->request->get('education_stage'))),
                $this->sortOrder($r->request->get('sort_order'))
            );
            if (!$r->request->has('active')) {
                $grade->deactivate();
            }
            $em->persist($grade);
            $em->flush();
            $this->addFlash('success', 'El grado fue creado.');
        } catch (\InvalidArgumentException|\ValueError|UniqueConstraintViolationException $e) {
            $this->addFlash('error', $e instanceof UniqueConstraintViolationException
                ? 'Ya existe un grado con ese código.' : $e->getMessage());
        }
        return $this->redirectToRoute('app_academic_grades');
    }

    #[Route('/{id}/edit', name: 'app_academic_grade_edit', methods: ['GET'])]
    public function edit(string $id, EntityManagerInterface $em): Response
    {
        return $this->render('academic_grade/edit.html.twig', [
            'grade' => $this->grade($em, $this->user()->tenant(), $id),
            'educationStages' => $this->stages(),
        ]);
    }

    #[Route('/{id}', name: 'app_academic_grade_update', methods: ['POST'])]
    public function update(string $id, Request $r, EntityManagerInterface $em): Response
    {
        $grade = $this->grade($em, $this->user()->tenant(), $id);
        if (!$this->isCsrfTokenValid('academic_grade_update_' . $grade->id(), (string) $r->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }
        try {
            $grade->changeCode(trim((string) $r->request->get('code')));
            $grade->rename(trim((string) $r->request->get('name')));
            $grade->changeEducationStage(EducationStage::from(trim((string) $r->request->get('education_stage'))));
            $grade->changeSortOrder($this->sortOrder($r->request->get('sort_order')));
            $r->request->has('active') ? $grade->activate() : $grade->deactivate();
            $em->flush();
            $this->addFlash('success', 'El grado fue actualizado.');
            return $this->redirectToRoute('app_academic_grades');
        } catch (\InvalidArgumentException|\ValueError|UniqueConstraintViolationException $e) {
            $this->addFlash('error', $e instanceof UniqueConstraintViolationException
                ? 'Ya existe un grado con ese código.' : $e->getMessage());
            return $this->render('academic_grade/edit.html.twig', [
                'grade' => $grade,'educationStages' => $this->stages(),
            ], new Response(status: 422));
        }
    }

    #[Route('/{id}/delete', name: 'app_academic_grade_delete', methods: ['POST'])]
    public function delete(string $id, Request $r, EntityManagerInterface $em): Response
    {
        $tenant = $this->user()->tenant();
        $grade = $this->grade($em, $tenant, $id);
        if (!$this->isCsrfTokenValid('academic_grade_delete_' . $grade->id(), (string) $r->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }
        if ($em->getRepository(AcademicGroup::class)->count(['tenant' => $tenant,'academicGrade' => $grade]) > 0) {
            $this->addFlash('error', 'No se puede eliminar un grado con grupos asociados; desactívelo.');
            return $this->redirectToRoute('app_academic_grades');
        }
        $em->remove($grade);
        $em->flush();
        $this->addFlash('success', 'El grado fue eliminado.');
        return $this->redirectToRoute('app_academic_grades');
    }

    private function user(): User
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }
        return $user;
    }

    private function grade(EntityManagerInterface $em, Tenant $tenant, string $id): AcademicGrade
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            throw $this->createNotFoundException('Grado no encontrado.');
        }
        $grade = $em->getRepository(AcademicGrade::class)->find($uuid);
        if (!$grade instanceof AcademicGrade || !$grade->tenant()->id()->equals($tenant->id())) {
            throw $this->createNotFoundException('Grado no encontrado.');
        }
        return $grade;
    }

    private function sortOrder(mixed $value): int
    {
        $v = trim((string) $value);
        if ($v === '' || !ctype_digit($v) || (int) $v > 65535) {
            throw new \InvalidArgumentException('El orden debe ser un entero entre 0 y 65535.');
        }
        return (int) $v;
    }

    /** @return list<array{value: string, label: string}> */
    private function stages(): array
    {
        return [
            ['value' => EducationStage::PRESCHOOL->value,'label' => 'Preescolar'],
            ['value' => EducationStage::BASIC_PRIMARY->value,'label' => 'Básica primaria'],
            ['value' => EducationStage::BASIC_SECONDARY->value,'label' => 'Básica secundaria'],
            ['value' => EducationStage::MEDIA->value,'label' => 'Media'],
        ];
    }
}
