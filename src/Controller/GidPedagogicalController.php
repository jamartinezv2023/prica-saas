<?php

declare(strict_types=1);

namespace App\Controller;

use App\Academic\Application\Security\TeacherAssignmentAccessPolicy;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\{AcademicPeriod, Enrollment, TeachingAssignment};
use App\Gid\Infrastructure\Persistence\Doctrine\Entity\GidPedagogicalEntry;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

final class GidPedagogicalController extends AbstractController
{
    #[Route('/gid/pedagogical', name: 'app_gid_pedagogical', methods: ['POST'])]
    public function index(Request $r, EntityManagerInterface $em, TeacherAssignmentAccessPolicy $policy): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_TEACHER');
        $u = $this->getUser();
        if (!$u instanceof User || $u->status() !== User::STATUS_ACTIVE || !$this->isCsrfTokenValid('gid_pedagogical', $r->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $aid = $r->request->getString('assignment');
        $sid = $r->request->getString('student');
        if (!Uuid::isValid($aid) || !Uuid::isValid($sid)) {
            throw $this->createNotFoundException();
        }
        $a = $em->find(TeachingAssignment::class, Uuid::fromString($aid));
        $today = new \DateTimeImmutable('today');
        if (!$a || !$policy->allows($u, $a->academicGroup(), $a, $today)) {
            throw $this->createNotFoundException();
        }
        /** @var list<Enrollment> $es */
        $es = $em->createQueryBuilder()->select('e')->from(Enrollment::class, 'e')->join('e.student', 's')->where('e.tenant=:t AND s.tenant=:t AND e.academicGroup=:g AND s.id=:s AND e.status=:active AND s.active=true AND e.enrolledOn<=:today')->setParameter('t', $u->tenantId(), 'uuid')->setParameter('g', $a->academicGroup()->id(), 'uuid')->setParameter('s', Uuid::fromString($sid), 'uuid')->setParameter('active', Enrollment::STATUS_ACTIVE)->setParameter('today', $today, 'date_immutable')->getQuery()->getResult();
        if (count($es) !== 1) {
            throw $this->createNotFoundException();
        } $e = $es[0];
        $periods = [];
        foreach ($em->getRepository(AcademicPeriod::class)->findBy(['tenant' => $u->tenant(),'academicYear' => $a->academicGroup()->academicYear()], ['startsOn' => 'ASC']) as $period) {
            if ($period->isActive() && $period->startsOn() <= $today && $period->endsOn() >= $today) {
                $periods[] = $period;
            }
        }
        $entries = $em->getRepository(GidPedagogicalEntry::class)->findBy(['assignment' => $a,'enrollment' => $e], ['createdAt' => 'ASC','id' => 'ASC']);
        $error = null;
        $action = $r->request->getString('action', 'view');
        if (!in_array($action, ['view','save'], true)) {
            return new Response('Operación desconocida.', 400);
        }
        if ($action === 'save') {
            $p = null;
            foreach ($periods as $candidate) {
                if ($candidate->id()->toRfc4122() === $r->request->getString('period') && $candidate->isActive() && $candidate->startsOn() <= $today && $candidate->endsOn() >= $today) {
                    $p = $candidate;
                }
            }
            if (!$p) {
                throw $this->createNotFoundException();
            }
            $parent = null;
            $pid = $r->request->getString('parent');
            foreach ($entries as $entry) {
                if ($entry->id()->toRfc4122() === $pid) {
                    $parent = $entry;
                }
            }
            if ($pid !== '' && !$parent) {
                throw $this->createNotFoundException();
            }
            try {
                $entry = new GidPedagogicalEntry($a, $e, $p, $u, $r->request->getString('kind'), $r->request->getString('content'), $parent);
                $em->persist($entry);
                $em->flush();
                $this->addFlash('success', 'Actuación pedagógica registrada.');
                return $this->redirectToRoute('app_gid_workspace', [], 303);
            } catch (\InvalidArgumentException|\DomainException $ex) {
                $error = 'Revise el contenido y el antecedente seleccionado.';
            }
        }
        $response = $this->render('gid/pedagogical.html.twig', ['assignment' => $aid,'student' => $sid,'studentName' => $e->student()->fullName(),'group' => $a->academicGroup()->code(),'subject' => $a->subject()->name(),'periods' => $periods,'activePeriodIds' => array_map(static fn(AcademicPeriod $p): string => $p->id()->toRfc4122(), $periods),'entries' => $entries,'error' => $error], new Response(status: $error === null ? 200 : 422));
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        return $response;
    }
}
