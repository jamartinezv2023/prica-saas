<?php

declare(strict_types=1);

namespace App\Controller;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Campus;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Institution;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/institution')]
final class InstitutionController extends AbstractController
{
    #[Route('', name: 'app_institution', methods: ['GET', 'POST'])]
    public function edit(Request $request, EntityManagerInterface $entityManager): Response
    {
        $user = $this->authenticatedUser();
        $tenant = $user->tenant();
        $institution = $entityManager->getRepository(Institution::class)
            ->findOneBy(['tenant' => $tenant]);

        if (!$request->isMethod('POST')) {
            return $this->render('institution/form.html.twig', [
                'institution' => $institution,
            ]);
        }

        if (!$this->isCsrfTokenValid(
            'institution',
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException('Token CSRF invalido.');
        }

        $legalName = trim((string) $request->request->get('legal_name'));

        if ('' === $legalName) {
            $this->addFlash('error', 'La razon social es obligatoria.');

            return $this->render(
                'institution/form.html.twig',
                ['institution' => $institution],
                new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY)
            );
        }

        try {
            if (!$institution instanceof Institution) {
                $institution = new Institution($tenant, $legalName);
                $entityManager->persist($institution);
            } else {
                $institution->rename($legalName);
            }

            $institution->changeIdentification(
                $this->nullableValue($request->request->get('nit')),
                $this->nullableValue($request->request->get('dane_code'))
            );
            $institution->changeContact(
                $this->nullableValue($request->request->get('email')),
                $this->nullableValue($request->request->get('phone'))
            );
            $institution->changeLocation(
                $this->nullableValue($request->request->get('address')),
                $this->nullableValue($request->request->get('municipality')),
                $this->nullableValue($request->request->get('department'))
            );
            $institution->changeTimeZone(
                trim((string) $request->request->get(
                    'time_zone',
                    Institution::DEFAULT_TIME_ZONE
                ))
            );
            $institution->changeTerritorialEntity(
                $this->nullableValue(
                    $request->request->get('territorial_entity')
                )
            );
            $entityManager->flush();
        } catch (\InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->render(
                'institution/form.html.twig',
                ['institution' => $institution],
                new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY)
            );
        }

        $this->addFlash('success', 'La informacion institucional fue guardada.');

        return $this->redirectToRoute('app_institution_show');
    }

    #[Route('/show', name: 'app_institution_show', methods: ['GET'])]
    public function show(EntityManagerInterface $entityManager): Response
    {
        $user = $this->authenticatedUser();
        $tenant = $user->tenant();
        $institution = $entityManager->getRepository(Institution::class)
            ->findOneBy(['tenant' => $tenant]);

        if (!$institution instanceof Institution) {
            return $this->redirectToRoute('app_institution');
        }

        $campuses = $entityManager->getRepository(Campus::class)->findBy(
            ['tenant' => $tenant, 'institution' => $institution],
            ['name' => 'ASC']
        );

        return $this->render('institution/show.html.twig', [
            'institution' => $institution,
            'campuses' => $campuses,
        ]);
    }

    #[Route('/delete', name: 'app_institution_delete', methods: ['POST'])]
    public function delete(Request $request, EntityManagerInterface $entityManager): Response
    {
        $user = $this->authenticatedUser();
        $tenant = $user->tenant();

        if (!$this->isCsrfTokenValid(
            'institution_delete',
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException('Token CSRF invalido.');
        }

        $institution = $entityManager->getRepository(Institution::class)
            ->findOneBy(['tenant' => $tenant]);

        if (!$institution instanceof Institution) {
            $this->addFlash('error', 'No existe una institucion para eliminar.');
            return $this->redirectToRoute('app_dashboard');
        }

        $campusCount = $entityManager->getRepository(Campus::class)->count([
            'tenant' => $tenant,
            'institution' => $institution,
        ]);

        if ($campusCount > 0) {
            $this->addFlash(
                'error',
                'No se puede eliminar la institucion mientras tenga sedes asociadas.'
            );
            return $this->redirectToRoute('app_institution_show');
        }

        $entityManager->remove($institution);
        $entityManager->flush();
        $this->addFlash('success', 'La institucion fue eliminada.');

        return $this->redirectToRoute('app_dashboard');
    }

    private function authenticatedUser(): User
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException(
                'No existe un usuario institucional autenticado.'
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
