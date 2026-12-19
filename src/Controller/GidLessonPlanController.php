<?php

declare(strict_types=1);

namespace App\Controller;

use App\Academic\Application\Security\TeacherAssignmentAccessPolicy;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\TeachingAssignment;
use App\Gid\Application\Service\GidLessonPlanWriter;
use App\Gid\Infrastructure\Persistence\Doctrine\Entity\GidLessonPlan;
use App\Gid\Infrastructure\Persistence\Doctrine\Entity\GidLessonPlanRevision;
use App\Gid\Infrastructure\Persistence\Doctrine\Entity\GidWeeklyFollowUp;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

#[Route('/gid/plans')]
final class GidLessonPlanController extends AbstractController
{
    #[Route('', name: 'app_gid_plans', methods: ['GET'])]
    public function index(EntityManagerInterface $em): Response
    {
        $actor = $this->actor();
        return $this->render('gid/plans/index.html.twig', [
            'plans' => $em->getRepository(GidLessonPlan::class)->findBy(
                ['tenant' => $actor->tenant(), 'createdBy' => $actor],
                ['updatedAt' => 'DESC'],
                100
            ),
        ]);
    }

    #[Route('/new', name: 'app_gid_plan_new', methods: ['GET', 'POST'])]
    public function create(Request $request, EntityManagerInterface $em, GidLessonPlanWriter $writer, TeacherAssignmentAccessPolicy $policy): Response
    {
        $actor = $this->actor();
        if ($request->isMethod('POST')) {
            $this->csrf($request, 'gid_plan_create');
            $assignment = $this->uuidEntity($em, TeachingAssignment::class, (string) $request->request->get('assignment_id', ''));
            if (!$assignment instanceof TeachingAssignment || !$policy->allows($actor, $assignment->academicGroup(), $assignment, new \DateTimeImmutable())) {
                throw $this->createNotFoundException();
            }
            try {
                $plan = $writer->create(
                    $assignment,
                    $actor,
                    (string) $request->request->get('title', ''),
                    (string) $request->request->get('objectives', ''),
                    (string) $request->request->get('activities', ''),
                    (string) $request->request->get('assessment', '')
                );
                return $this->redirectToRoute('app_gid_plan_show', ['id' => $plan->id()->toRfc4122()]);
            } catch (\DomainException|\InvalidArgumentException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }
        $assignments = $em->getRepository(TeachingAssignment::class)->findBy(
            ['tenant' => $actor->tenant(), 'teacher' => $actor, 'active' => true]
        );
        $assignments = array_filter($assignments, fn($a) => $policy->allows($actor, $a->academicGroup(), $a, new \DateTimeImmutable()));
        return $this->render('gid/plans/form.html.twig', ['plan' => null, 'assignments' => $assignments]);
    }

    #[Route('/{id}', name: 'app_gid_plan_show', requirements: ['id' => '[0-9a-fA-F-]{36}'], methods: ['GET'])]
    public function show(string $id, EntityManagerInterface $em, TeacherAssignmentAccessPolicy $policy): Response
    {
        $plan = $this->ownedPlan($em, $id);
        return $this->render('gid/plans/show.html.twig', [
            'plan' => $plan,
            'can_write' => $policy->allows($this->actor(), $plan->assignment()->academicGroup(), $plan->assignment(), new \DateTimeImmutable()),
            'revisions' => $em->getRepository(GidLessonPlanRevision::class)->findBy(['plan' => $plan], ['revisionNumber' => 'DESC']),
            'weeks' => $em->getRepository(GidWeeklyFollowUp::class)->findBy(['plan' => $plan], ['weekStart' => 'DESC']),
        ]);
    }

    #[Route('/{id}/edit', name: 'app_gid_plan_edit', requirements: ['id' => '[0-9a-fA-F-]{36}'], methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request, EntityManagerInterface $em, GidLessonPlanWriter $writer, TeacherAssignmentAccessPolicy $policy): Response
    {
        $plan = $this->ownedPlan($em, $id);
        if (!$policy->allows($this->actor(), $plan->assignment()->academicGroup(), $plan->assignment(), new \DateTimeImmutable())) {
            throw $this->createAccessDeniedException();
        }
        if ($request->isMethod('POST')) {
            $this->csrf($request, 'gid_plan_edit_' . $id);
            try {
                $writer->revise(
                    $plan->id(),
                    $this->actor(),
                    (int) $request->request->get('version', 0),
                    (string) $request->request->get('title', ''),
                    (string) $request->request->get('objectives', ''),
                    (string) $request->request->get('activities', ''),
                    (string) $request->request->get('assessment', '')
                );
                return $this->redirectToRoute('app_gid_plan_show', ['id' => $id]);
            } catch (\DomainException|\InvalidArgumentException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }
        return $this->render('gid/plans/form.html.twig', ['plan' => $plan, 'assignments' => []]);
    }

    #[Route('/{id}/action', name: 'app_gid_plan_action', requirements: ['id' => '[0-9a-fA-F-]{36}'], methods: ['POST'])]
    public function action(string $id, Request $request, EntityManagerInterface $em, GidLessonPlanWriter $writer, TeacherAssignmentAccessPolicy $policy): Response
    {
        $plan = $this->ownedPlan($em, $id);
        if (!$policy->allows($this->actor(), $plan->assignment()->academicGroup(), $plan->assignment(), new \DateTimeImmutable())) {
            throw $this->createAccessDeniedException();
        }
        $this->csrf($request, 'gid_plan_action_' . $id);
        $version = (int) $request->request->get('version', 0);
        $actor = $this->actor();
        try {
            match ((string) $request->request->get('action', '')) {
                'submit' => $writer->submit($plan->id(), $actor, $version),
                'archive' => $writer->archive($plan->id(), $actor, $version),
                'restore' => $writer->restore($plan->id(), $actor, $version),
                default => throw new \InvalidArgumentException('GID_ACTION_INVALID'),
            };
        } catch (\DomainException|\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
        }
        return $this->redirectToRoute('app_gid_plan_show', ['id' => $id]);
    }

    #[Route('/{id}/weeks', name: 'app_gid_plan_week_new', requirements: ['id' => '[0-9a-fA-F-]{36}'], methods: ['POST'])]
    public function week(string $id, Request $request, EntityManagerInterface $em, GidLessonPlanWriter $writer, TeacherAssignmentAccessPolicy $policy): Response
    {
        $plan = $this->ownedPlan($em, $id);
        if (!$policy->allows($this->actor(), $plan->assignment()->academicGroup(), $plan->assignment(), new \DateTimeImmutable())) {
            throw $this->createAccessDeniedException();
        }
        $this->csrf($request, 'gid_plan_week_' . $id);
        try {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $request->request->get('week_start', ''));
            if (!$date || $date->format('Y-m-d') !== $request->request->getString('week_start')) {
                throw new \InvalidArgumentException('GID_WEEK_DATE_INVALID');
            }
            $writer->recordWeek(
                $plan->id(),
                $this->actor(),
                $date,
                (string) $request->request->get('progress', ''),
                (string) $request->request->get('adjustments', '')
            );
        } catch (\Doctrine\DBAL\Exception\UniqueConstraintViolationException $e) {
            if (!str_contains($e->getMessage(), 'uq_gid_weekly_plan_week')) {
                throw $e;
            }
            $this->addFlash(
                'error',
                'Ya existe un seguimiento para este plan y esta semana.'
            );
        } catch (\DomainException|\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
        }
        return $this->redirectToRoute('app_gid_plan_show', ['id' => $id]);
    }


    #[Route('/{id}/weeks/{weekId}/edit', name: 'app_gid_plan_week_edit', requirements: ['id' => '[0-9a-fA-F-]{36}', 'weekId' => '[0-9a-fA-F-]{36}'], methods: ['POST'])]
    public function editWeek(string $id, string $weekId, Request $request, EntityManagerInterface $em, GidLessonPlanWriter $writer, TeacherAssignmentAccessPolicy $policy): Response
    {
        $plan = $this->ownedPlan($em, $id);
        if (!$policy->allows($this->actor(), $plan->assignment()->academicGroup(), $plan->assignment(), new \DateTimeImmutable())) {
            throw $this->createAccessDeniedException();
        }
        $this->csrf($request, 'gid_week_edit_' . $weekId);
        $week = $this->uuidEntity($em, GidWeeklyFollowUp::class, $weekId);
        if (!$week instanceof GidWeeklyFollowUp || !$week->plan()->id()->equals($plan->id())) {
            throw $this->createNotFoundException();
        }
        try {
            $writer->reviseWeek(
                $week->id(),
                $this->actor(),
                (int) $request->request->get('version', 0),
                (string) $request->request->get('progress', ''),
                (string) $request->request->get('adjustments', '')
            );
        } catch (\DomainException|\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
        }
        return $this->redirectToRoute('app_gid_plan_show', ['id' => $id]);
    }

    #[Route('/{id}/weeks/{weekId}/archive', name: 'app_gid_plan_week_archive', requirements: ['id' => '[0-9a-fA-F-]{36}', 'weekId' => '[0-9a-fA-F-]{36}'], methods: ['POST'])]
    public function archiveWeek(string $id, string $weekId, Request $request, EntityManagerInterface $em, GidLessonPlanWriter $writer, TeacherAssignmentAccessPolicy $policy): Response
    {
        $plan = $this->ownedPlan($em, $id);
        if (!$policy->allows($this->actor(), $plan->assignment()->academicGroup(), $plan->assignment(), new \DateTimeImmutable())) {
            throw $this->createAccessDeniedException();
        }
        $this->csrf($request, 'gid_week_archive_' . $weekId);
        $week = $this->uuidEntity($em, GidWeeklyFollowUp::class, $weekId);
        if (!$week instanceof GidWeeklyFollowUp || !$week->plan()->id()->equals($plan->id())) {
            throw $this->createNotFoundException();
        }
        try {
            $writer->archiveWeek($week->id(), $this->actor(), (int) $request->request->get('version', 0));
        } catch (\DomainException|\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
        }
        return $this->redirectToRoute('app_gid_plan_show', ['id' => $id]);
    }

    private function actor(): User
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_TEACHER');
        $user = $this->getUser();
        if (!$user instanceof User || $user->status() !== User::STATUS_ACTIVE
            || !in_array('ROLE_TEACHER', $user->getRoles(), true)) {
            throw $this->createAccessDeniedException();
        }
        return $user;
    }

    private function csrf(Request $request, string $tokenId): void
    {
        if (!$this->isCsrfTokenValid($tokenId, (string) $request->request->get('_token', ''))) {
            throw $this->createAccessDeniedException('CSRF inválido');
        }
    }

    /** @param class-string $class */
    private function uuidEntity(EntityManagerInterface $em, string $class, string $id): ?object
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        return $em->find($class, Uuid::fromString($id));
    }

    private function ownedPlan(EntityManagerInterface $em, string $id): GidLessonPlan
    {
        $plan = $this->uuidEntity($em, GidLessonPlan::class, $id);
        $actor = $this->actor();
        if (!$plan instanceof GidLessonPlan
            || !$plan->tenant()->id()->equals($actor->tenantId())
            || !$plan->createdBy()->id()->equals($actor->id())
            || !$plan->assignment()->teacher()->id()->equals($actor->id())) {
            throw $this->createNotFoundException();
        }
        return $plan;
    }
}
