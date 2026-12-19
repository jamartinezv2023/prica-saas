<?php

declare(strict_types=1);

namespace App\Controller;

use App\Academic\Application\Security\TeacherAssignmentAccessPolicy;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\{AcademicPeriod, TeachingAssignment};
use App\Gid\Infrastructure\Persistence\Doctrine\Entity\{GidAreaRevision, GidLessonPlan, GidLessonPlanRevision};
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;

final class GidAreaController extends AbstractController
{
    #[Route('/gid/area', name: 'app_gid_area', methods: ['GET', 'POST'])]
    public function index(Request $request, EntityManagerInterface $em, TeacherAssignmentAccessPolicy $policy): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_TEACHER');
        $actor = $this->getUser();
        if (!$actor instanceof User || $actor->status() !== User::STATUS_ACTIVE
            || !in_array('ROLE_TEACHER', $actor->getRoles(), true)
            || !in_array($actor->tenant()->status(), ['ACTIVE', 'TRIAL'], true)) {
            throw $this->createAccessDeniedException();
        }

        $today = new \DateTimeImmutable('today');
        $assignments = [];
        $years = [];
        foreach ($em->getRepository(TeachingAssignment::class)->findBy([
            'tenant' => $actor->tenant(), 'teacher' => $actor, 'active' => true,
        ]) as $assignment) {
            if ($policy->allows($actor, $assignment->academicGroup(), $assignment, $today)) {
                $assignments[$assignment->id()->toRfc4122()] = $assignment;
                $years[$assignment->academicYear()->id()->toRfc4122()] = true;
            }
        }
        $periods = [];
        foreach ($em->getRepository(AcademicPeriod::class)->findBy([
            'tenant' => $actor->tenant(), 'status' => AcademicPeriod::STATUS_ACTIVE,
        ], ['startsOn' => 'ASC']) as $period) {
            if (isset($years[$period->academicYear()->id()->toRfc4122()]) && $this->periodIsCurrent($period, $today)) {
                $periods[$period->id()->toRfc4122()] = $period;
            }
        }
        $revisions = [];
        $latest = [];
        foreach ($em->getRepository(GidAreaRevision::class)->findBy(['author' => $actor], ['revisionNumber' => 'DESC']) as $revision) {
            if (!$revision->assignment()->tenant()->id()->equals($actor->tenantId())
                || !$revision->period()->tenant()->id()->equals($actor->tenantId())) {
                continue;
            }
            $revisions[$revision->id()->toRfc4122()] = $revision;
            $series = $revision->seriesId()->toRfc4122();
            $latest[$series] ??= $revision;
        }

        $error = null;
        $status = 200;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('gid_area', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }
            $action = $request->request->getString('action');
            if (!in_array($action, ['save', 'reuse'], true)) {
                return new Response('Operación curricular inválida.', 400);
            }
            $assignment = $assignments[$request->request->getString('assignment')] ?? null;
            if (!$assignment instanceof TeachingAssignment) {
                throw $this->createNotFoundException();
            }
            $revisionId = $request->request->getString('revision');
            $previous = $revisions[$revisionId] ?? null;
            if ($revisionId !== '' && !$previous instanceof GidAreaRevision) {
                throw $this->createNotFoundException();
            }
            if ($previous !== null && !$latest[$previous->seriesId()->toRfc4122()]->id()->equals($previous->id())) {
                $error = 'La revisión ya fue actualizada. Abra la versión vigente antes de continuar.';
                $status = 409;
            } else {
                try {
                    if ($action === 'reuse') {
                        if (!$previous instanceof GidAreaRevision
                            || !isset($assignments[$previous->assignment()->id()->toRfc4122()])
                            || !isset($periods[$previous->period()->id()->toRfc4122()])
                            || !$previous->compatible($assignment, $actor)) {
                            throw new \DomainException('Contexto de reutilización incompatible.');
                        }
                        $content = $previous->content();
                        $plan = new GidLessonPlan(
                            $actor->tenant(),
                            $assignment,
                            $actor,
                            $content['title'],
                            $content['outcomes'],
                            $content['methodology'],
                            $content['criteria']
                        );
                        $plan->attachAreaRevision($previous, $actor);
                        $em->persist($plan);
                        $em->persist(new GidLessonPlanRevision($plan, $actor));
                        $em->flush();

                        return $this->redirectToRoute('app_gid_plan_show', ['id' => $plan->id()->toRfc4122()]);
                    }

                    $period = $periods[$request->request->getString('period')] ?? null;
                    if (!$period instanceof AcademicPeriod || !$period->academicYear()->id()->equals($assignment->academicYear()->id())) {
                        throw new \DomainException('El período no corresponde al año académico de la asignación.');
                    }
                    $content = [];
                    foreach (['title', 'competencies', 'outcomes', 'criteria', 'methodology', 'dua', 'resources'] as $field) {
                        $content[$field] = $request->request->getString($field);
                    }
                    $revision = new GidAreaRevision($assignment, $period, $actor, $content, $previous);
                    $em->persist($revision);
                    $em->flush();
                    $this->addFlash('success', 'Revisión de área guardada correctamente.');

                    return $this->redirectToRoute('app_gid_area');
                } catch (UniqueConstraintViolationException) {
                    // The database unique constraint also rejects simultaneous successors.
                    return new Response('Conflicto de versiones. Vuelva a abrir la planeación de área.', 409);
                } catch (\DomainException|\InvalidArgumentException) {
                    $error = 'Revise los campos obligatorios, el período y la compatibilidad curricular.';
                    $status = 422;
                }
            }
        }

        $editable = [];
        $reuseTargets = [];
        foreach ($latest as $revision) {
            $id = $revision->id()->toRfc4122();
            if (!isset($assignments[$revision->assignment()->id()->toRfc4122()])
                || !isset($periods[$revision->period()->id()->toRfc4122()])) {
                continue;
            }
            $editable[$id] = true;
            foreach ($assignments as $target) {
                if ($revision->compatible($target, $actor)) {
                    $reuseTargets[$id][] = $target;
                }
            }
        }

        $response = $this->render('gid/area.html.twig', [
            'assignments' => $assignments, 'periods' => $periods, 'revisions' => $revisions,
            'editable' => $editable, 'reuse_targets' => $reuseTargets, 'error' => $error,
        ], new Response(status: $status));
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    private function periodIsCurrent(AcademicPeriod $period, \DateTimeImmutable $today): bool
    {
        $day = $today->format('Y-m-d');

        return $period->isActive()
            && $period->academicYear()->isActive()
            && $day >= $period->startsOn()->format('Y-m-d')
            && $day <= $period->endsOn()->format('Y-m-d');
    }
}
