<?php

declare(strict_types=1);

namespace App\Controller;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Campus;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Institution;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class WebController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function home(): Response
    {
        return $this->render('home/index.html.twig');
    }

    #[Route('/dashboard', name: 'app_dashboard', methods: ['GET'])]
    public function dashboard(EntityManagerInterface $entityManager): Response
    {
        $user = $this->authenticatedUser();
        $tenant = $user->tenant();

        $institution = $entityManager
            ->getRepository(Institution::class)
            ->findOneBy(['tenant' => $tenant]);

        $campuses = [];

        if ($institution instanceof Institution) {
            $campuses = $entityManager
                ->getRepository(Campus::class)
                ->findBy(
                    ['tenant' => $tenant, 'institution' => $institution],
                    ['name' => 'ASC']
                );
        }

        return $this->render('dashboard/index.html.twig', [
            'institution' => $institution,
            'campuses' => $campuses,
            'campusCount' => count($campuses),
        ]);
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
}
