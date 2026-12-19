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

final class GidCollectiveController extends AbstractController
{
    #[Route('/gid/collective', name: 'app_gid_collective', methods: ['POST'])]
    public function index(Request $r, EntityManagerInterface $em, TeacherAssignmentAccessPolicy $policy): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_TEACHER');
        $u = $this->getUser();
        $today = new \DateTimeImmutable('today');
        if (!$u instanceof User || $u->status() !== User::STATUS_ACTIVE || !$this->isCsrfTokenValid('gid_collective', $r->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $id = $r->request->getString('assignment');
        if (!Uuid::isValid($id)) {
            throw $this->createNotFoundException();
        }
        $a = $em->find(TeachingAssignment::class, Uuid::fromString($id));
        if (!$a || !$policy->allows($u, $a->academicGroup(), $a, $today)) {
            throw $this->createNotFoundException();
        }
        /** @var list<Enrollment> $es */
        $es = $em->createQueryBuilder()->select('e', 's')->from(Enrollment::class, 'e')->join('e.student', 's')->where('e.tenant=:t AND s.tenant=:t AND e.academicGroup=:g AND e.status=:active AND s.active=true AND e.enrolledOn<=:today')->setParameter('t', $u->tenantId(), 'uuid')->setParameter('g', $a->academicGroup()->id(), 'uuid')->setParameter('active', Enrollment::STATUS_ACTIVE)->setParameter('today', $today, 'date_immutable')->orderBy('s.lastNames', 'ASC')->addOrderBy('s.firstNames', 'ASC')->getQuery()->getResult();
        $options = [];
        foreach ($es as $e) {
            $sid = $e->student()->id()->toRfc4122();
            if (isset($options[$sid])) {
                throw $this->createNotFoundException();
            } $options[$sid] = $e;
        }
        $periods = [];
        foreach ($em->getRepository(AcademicPeriod::class)->findBy(['tenant' => $u->tenant(),'academicYear' => $a->academicGroup()->academicYear()]) as $p) {
            if ($p->isActive() && $p->startsOn() <= $today && $p->endsOn() >= $today) {
                $periods[$p->id()->toRfc4122()] = $p;
            }
        }
        $error = null;
        $action = $r->request->getString('action', 'view');
        if (!in_array($action, ['view','save'], true)) {
            return new Response('Operación desconocida.', 400);
        }
        if ($action === 'save') {
            $selected = $r->request->all('students');
            $p = $periods[$r->request->getString('period')] ?? null;
            if (!$p || !$selected || count($selected) > 200) {
                throw $this->createNotFoundException();
            }
            $categories = ['ASSESSMENT' => 'Evaluación formativa','ACADEMIC' => 'Seguimiento académico','IMPROVEMENT' => 'Mejoramiento','PROJECT' => 'Proyecto transversal','EXPERIENCE' => 'Experiencia significativa','ENVIRONMENT' => 'Actividad ambiental'];
            $category = $r->request->getString('category');
            if (!isset($categories[$category])) {
                throw $this->createNotFoundException();
            }
            $title = trim($r->request->getString('title'));
            $description = trim($r->request->getString('content'));
            $goal = trim($r->request->getString('goal'));
            if ($title === '' || strlen($title) > 200 || $description === '' || strlen($description) > 9000 || strlen($goal) > 1500) {
                return new Response('Revise título, descripción y meta.', 422);
            }
            $content = '[' . $categories[$category] . '] ' . $title . "\n" . $description . "\nMeta: " . $goal;
            $batch = [];
            $seen = [];
            try {
                foreach ($selected as $sid) {
                    if (!is_string($sid) || !isset($options[$sid]) || isset($seen[$sid])) {
                        throw $this->createNotFoundException();
                    } $seen[$sid] = true;
                    $batch[] = new GidPedagogicalEntry($a, $options[$sid], $p, $u, 'ASSESSMENT', $content, null);
                }
                foreach ($batch as $entry) {
                    $em->persist($entry);
                } $em->flush();
                $this->addFlash('success', sprintf('%d actuaciones individuales registradas en una operacion colectiva.', count($batch)));
                return $this->redirectToRoute('app_gid_workspace', [], 303);
            } catch (\InvalidArgumentException|\DomainException $ex) {
                $error = 'Revise la descripcion.';
            }
        }
        $response = $this->render('gid/collective.html.twig', ['assignment' => $id,'group' => $a->academicGroup()->code(),'subject' => $a->subject()->name(),'options' => $options,'periods' => $periods,'error' => $error], new Response(status: $error === null ? 200 : 422));
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        return $response;
    }
}
