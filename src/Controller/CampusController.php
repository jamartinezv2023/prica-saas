<?php

declare(strict_types=1);

namespace App\Controller;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\SchoolShift;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Campus;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Institution;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/campuses')]
final class CampusController extends AbstractController
{
    #[Route('', name: 'app_campuses', methods: ['GET'])]
    public function index(EntityManagerInterface $entityManager): Response
    {
        $user = $this->authenticatedUser();
        if (null === $entityManager->getRepository(Institution::class)->findOneBy(['tenant' => $user->tenant()])) {
            return $this->render('setup/blocked.html.twig', [
                'heading' => 'Sedes pendientes de configuración',
                'issues' => ['El tenant actual no tiene una institución registrada.'],
            ], new Response(status: Response::HTTP_CONFLICT));
        }

        [$tenant, $institution] = $this->institutionContext($entityManager);

        $campuses = $entityManager
            ->getRepository(Campus::class)
            ->findBy(
                ['tenant' => $tenant, 'institution' => $institution],
                ['name' => 'ASC']
            );

        $shiftCounts = [];

        foreach ($campuses as $campus) {
            $shiftCounts[(string) $campus->id()] = $entityManager
                ->getRepository(SchoolShift::class)
                ->count(['campus' => $campus]);
        }

        return $this->render('campus/index.html.twig', [
            'institution' => $institution,
            'campuses' => $campuses,
            'shift_counts' => $shiftCounts,
        ]);
    }

    #[Route('/new', name: 'app_campus_new', methods: ['GET'])]
    public function new(EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $user = $this->authenticatedUser();
        if (null === $entityManager->getRepository(Institution::class)->findOneBy(['tenant' => $user->tenant()])) {
            return $this->render('setup/blocked.html.twig', [
                'heading' => 'Sedes pendientes de configuración',
                'issues' => ['El tenant actual no tiene una institución registrada.'],
            ], new Response(status: Response::HTTP_CONFLICT));
        }

        [, $institution] = $this->institutionContext($entityManager);

        return $this->render('campus/form.html.twig', [
            'institution' => $institution,
            'campus' => null,
            'form_action' => 'app_campus_create',
        ]);
    }

    #[Route('', name: 'app_campus_create', methods: ['POST'])]
    public function create(
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        [$tenant, $institution] = $this->institutionContext($entityManager);

        if (!$this->isCsrfTokenValid(
            'campus_create',
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }

        try {
            $campus = new Campus(
                $tenant,
                $institution,
                trim((string) $request->request->get('name'))
            );

            $this->applyChanges($campus, $request);
            $entityManager->persist($campus);
            $entityManager->flush();

            $this->addFlash('success', 'La sede fue creada correctamente.');

            return $this->redirectToRoute('app_campuses');
        } catch (
            \InvalidArgumentException |
            UniqueConstraintViolationException $exception
        ) {
            $this->addFlash(
                'error',
                $exception instanceof UniqueConstraintViolationException
                    ? 'Ya existe una sede con ese nombre.'
                    : $exception->getMessage()
            );

            return $this->render(
                'campus/form.html.twig',
                [
                    'institution' => $institution,
                    'campus' => null,
                    'form_action' => 'app_campus_create',
                ],
                new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY)
            );
        }
    }

    #[Route('/{id}/edit', name: 'app_campus_edit', methods: ['GET'])]
    public function edit(
        string $id,
        EntityManagerInterface $entityManager
    ): Response {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        [, $institution] = $this->institutionContext($entityManager);

        $campus = $this->ownedCampus($id, $entityManager, $institution);

        return $this->render('campus/form.html.twig', [
            'institution' => $institution,
            'campus' => $campus,
            'form_action' => 'app_campus_update',
        ]);
    }

    #[Route('/{id}', name: 'app_campus_update', methods: ['POST'])]
    public function update(
        string $id,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        [, $institution] = $this->institutionContext($entityManager);

        $campus = $this->ownedCampus($id, $entityManager, $institution);

        if (!$this->isCsrfTokenValid(
            'campus_update_' . $campus->id(),
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }

        try {
            $campus->rename(
                trim((string) $request->request->get('name'))
            );

            $this->applyChanges($campus, $request);
            $entityManager->flush();

            $this->addFlash('success', 'La sede fue actualizada.');

            return $this->redirectToRoute('app_campuses');
        } catch (
            \InvalidArgumentException |
            UniqueConstraintViolationException $exception
        ) {
            $this->addFlash(
                'error',
                $exception instanceof UniqueConstraintViolationException
                    ? 'Ya existe una sede con ese nombre.'
                    : $exception->getMessage()
            );

            return $this->render(
                'campus/form.html.twig',
                [
                    'institution' => $institution,
                    'campus' => $campus,
                    'form_action' => 'app_campus_update',
                ],
                new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY)
            );
        }
    }

    #[Route('/{id}/delete', name: 'app_campus_delete', methods: ['POST'])]
    public function delete(
        string $id,
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        [, $institution] = $this->institutionContext($entityManager);

        $campus = $this->ownedCampus($id, $entityManager, $institution);

        if (!$this->isCsrfTokenValid(
            'campus_delete_' . $campus->id(),
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }

        $shiftCount = $entityManager
            ->getRepository(SchoolShift::class)
            ->count(['campus' => $campus]);

        if ($shiftCount > 0) {
            $this->addFlash(
                'error',
                'No se puede eliminar una sede con jornadas asociadas. Desactívela o retire primero sus dependencias.'
            );

            return $this->redirectToRoute('app_campuses');
        }

        $entityManager->remove($campus);
        $entityManager->flush();

        $this->addFlash('success', 'La sede fue eliminada.');

        return $this->redirectToRoute('app_campuses');
    }

    #[Route('/legacy/current', name: 'app_campus', methods: ['GET'])]
    public function legacy(): Response
    {
        return $this->redirectToRoute('app_campuses');
    }

    private function applyChanges(Campus $campus, Request $request): void
    {
        $campus->changeDaneCode(
            $this->nullableValue($request->request->get('dane_code'))
        );

        $campus->changeAddress(
            $this->nullableValue($request->request->get('address'))
        );
        $campus->changeTerritorialZone(
            (string) $request->request->get(
                'territorial_zone',
                Campus::TERRITORIAL_ZONE_UNSPECIFIED
            )
        );

        if ($request->request->has('active')) {
            $campus->activate();
        } else {
            $campus->deactivate();
        }
    }

    /**
     * @return array{Tenant, Institution}
     */
    private function institutionContext(
        EntityManagerInterface $entityManager
    ): array {
        $user = $this->authenticatedUser();
        $tenant = $user->tenant();

        $institution = $entityManager
            ->getRepository(Institution::class)
            ->findOneBy(['tenant' => $tenant]);

        if (!$institution instanceof Institution) {
            throw $this->createNotFoundException(
                'Primero debe registrar la institución.'
            );
        }

        return [$tenant, $institution];
    }

    private function ownedCampus(
        string $id,
        EntityManagerInterface $entityManager,
        Institution $institution
    ): Campus {
        $campus = $entityManager
            ->getRepository(Campus::class)
            ->find($id);

        if (
            !$campus instanceof Campus
            || !$campus->institution()->id()->equals($institution->id())
        ) {
            throw $this->createNotFoundException(
                'La sede solicitada no existe.'
            );
        }

        return $campus;
    }

    private function authenticatedUser(): User
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException(
                'Usuario autenticado inválido.'
            );
        }

        return $user;
    }

    private function nullableValue(mixed $value): ?string
    {
        $value = trim((string) $value);
        return '' === $value ? null : $value;
    }
}
