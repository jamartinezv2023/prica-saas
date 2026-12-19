<?php

declare(strict_types=1);

namespace App\Controller;

use App\Academic\Application\Security\TeacherAssignmentAccessPolicy;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\TeachingAssignment;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class GidAccessController extends AbstractController
{
    #[Route('/gid/access', name: 'app_gid_access', methods: ['GET'])]
    public function index(EntityManagerInterface $em, TeacherAssignmentAccessPolicy $policy): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $u = $this->getUser();
        if (!$u instanceof User || $u->status() !== User::STATUS_ACTIVE) {
            throw $this->createAccessDeniedException();
        }
        $rows = [];
        $today = new \DateTimeImmutable('today');
        foreach ($em->getRepository(TeachingAssignment::class)->findBy(['tenant' => $u->tenant(),'teacher' => $u]) as $a) {
            $rows[] = ['group' => $a->academicGroup()->code(),'institution' => $a->academicGroup()->campus()->institution()->legalName(),'campus' => $a->academicGroup()->campus()->name(),'year' => $a->academicYear()->year(),'subject' => $a->subject()->name(),'valid' => $policy->allows($u, $a->academicGroup(), $a, $today)];
        }
        $response = $this->render('gid/access.html.twig', ['email' => $u->email(),'roles' => $u->getRoles(),'teacher' => $this->isGranted('ROLE_TEACHER'),'reader' => $this->isGranted('ROLE_PEDAGOGICAL_HISTORY_READER'),'rows' => $rows,'valid' => count(array_filter($rows, static fn($r) => $r['valid']))]);
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
