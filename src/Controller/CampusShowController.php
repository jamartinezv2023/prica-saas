<?php

declare(strict_types=1);

namespace App\Controller;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\SchoolShift;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Campus;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Institution;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CampusShowController extends AbstractController
{
    #[Route('/campuses/{id}/show', name: 'app_campus_show', methods: ['GET'])]
    public function __invoke(string $id, EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException(
                'Se requiere una sesion institucional valida.'
            );
        }

        $tenant = $user->tenant();
        $institution = $entityManager->getRepository(Institution::class)
            ->findOneBy(['tenant' => $tenant]);

        if (!$institution instanceof Institution) {
            throw $this->createNotFoundException('Institucion no configurada.');
        }

        $campus = $entityManager->getRepository(Campus::class)->findOneBy([
            'id' => $id,
            'tenant' => $tenant,
            'institution' => $institution,
        ]);

        if (!$campus instanceof Campus) {
            throw $this->createNotFoundException(
                'Sede no encontrada para la institucion activa.'
            );
        }

        $shifts = $entityManager->getRepository(SchoolShift::class)->findBy(
            ['campus' => $campus],
            ['name' => 'ASC']
        );

        return $this->render('campus/show.html.twig', [
            'institution' => $institution,
            'campus' => $campus,
            'shifts' => $shifts,
        ]);
    }
}
