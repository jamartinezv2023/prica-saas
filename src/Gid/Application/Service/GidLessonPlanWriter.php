<?php

declare(strict_types=1);

namespace App\Gid\Application\Service;

use App\Academic\Application\Security\TeacherAssignmentAccessPolicy;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\TeachingAssignment;
use App\Gid\Infrastructure\Persistence\Doctrine\Entity\GidLessonPlan;
use App\Gid\Infrastructure\Persistence\Doctrine\Entity\GidLessonPlanRevision;
use App\Gid\Infrastructure\Persistence\Doctrine\Entity\GidWeeklyFollowUp;
use App\Gid\Infrastructure\Persistence\Doctrine\Entity\GidWeeklyFollowUpRevision;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/** Application boundary; call only after HTTP authentication and CSRF checks. */
final class GidLessonPlanWriter
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly TeacherAssignmentAccessPolicy $assignmentPolicy) {}

    public function create(
        TeachingAssignment $assignment,
        User $actor,
        string $title,
        string $objectives,
        string $activities,
        ?string $assessment = null
    ): GidLessonPlan {
        $this->assertAssignmentOwner($assignment, $actor);
        return $this->em->wrapInTransaction(function () use ($assignment, $actor, $title, $objectives, $activities, $assessment): GidLessonPlan {
            $plan = new GidLessonPlan($assignment->tenant(), $assignment, $actor, $title, $objectives, $activities, $assessment);
            $this->em->persist($plan);
            $this->em->persist(new GidLessonPlanRevision($plan, $actor));
            return $plan;
        });
    }

    public function revise(
        Uuid $planId,
        User $actor,
        int $expectedVersion,
        string $title,
        string $objectives,
        string $activities,
        ?string $assessment = null
    ): GidLessonPlan {
        return $this->em->wrapInTransaction(function () use ($planId, $actor, $expectedVersion, $title, $objectives, $activities, $assessment): GidLessonPlan {
            $plan = $this->lockedOwnedPlan($planId, $actor);
            $this->assertExpectedVersion($plan, $expectedVersion);
            $plan->revise($title, $objectives, $activities, $assessment);
            $this->em->persist(new GidLessonPlanRevision($plan, $actor));
            return $plan;
        });
    }

    public function submit(Uuid $planId, User $actor, int $expectedVersion): GidLessonPlan
    {
        return $this->em->wrapInTransaction(function () use ($planId, $actor, $expectedVersion): GidLessonPlan {
            $plan = $this->lockedOwnedPlan($planId, $actor);
            $this->assertExpectedVersion($plan, $expectedVersion);
            $plan->submit();
            $this->em->persist(new GidLessonPlanRevision($plan, $actor));
            return $plan;
        });
    }

    public function recordWeek(
        Uuid $planId,
        User $actor,
        \DateTimeImmutable $weekStart,
        string $progress,
        ?string $adjustments = null
    ): GidWeeklyFollowUp {
        return $this->em->wrapInTransaction(function () use ($planId, $actor, $weekStart, $progress, $adjustments): GidWeeklyFollowUp {
            $plan = $this->lockedOwnedPlan($planId, $actor);
            if ($plan->status() === GidLessonPlan::STATUS_ARCHIVED) {
                throw new \DomainException('GID_PLAN_ARCHIVED');
            }
            $this->assertWeekDate($plan, $weekStart);
            $followUp = new GidWeeklyFollowUp($plan, $actor, $weekStart, $progress, $adjustments);
            $this->em->persist($followUp);
            $this->em->persist(new GidWeeklyFollowUpRevision($followUp, $actor));
            return $followUp;
        });
    }

    public function archive(Uuid $planId, User $actor, int $expectedVersion): GidLessonPlan
    {
        return $this->em->wrapInTransaction(function () use ($planId, $actor, $expectedVersion): GidLessonPlan {
            $plan = $this->lockedOwnedPlan($planId, $actor);
            $this->assertExpectedVersion($plan, $expectedVersion);
            $plan->archive();
            $this->em->persist(new GidLessonPlanRevision($plan, $actor));
            return $plan;
        });
    }

    public function restore(Uuid $planId, User $actor, int $expectedVersion): GidLessonPlan
    {
        return $this->em->wrapInTransaction(function () use ($planId, $actor, $expectedVersion): GidLessonPlan {
            $plan = $this->lockedOwnedPlan($planId, $actor);
            $this->assertExpectedVersion($plan, $expectedVersion);
            $this->assertAssignmentOwner($plan->assignment(), $actor);
            $plan->restore();
            $this->em->persist(new GidLessonPlanRevision($plan, $actor));
            return $plan;
        });
    }

    public function reviseWeek(Uuid $id, User $actor, int $expectedVersion, string $progress, ?string $adjustments): GidWeeklyFollowUp
    {
        return $this->em->wrapInTransaction(function () use ($id, $actor, $expectedVersion, $progress, $adjustments): GidWeeklyFollowUp {
            $week = $this->lockedOwnedWeek($id, $actor);
            if ($week->version() !== $expectedVersion) {
                throw new \DomainException('GID_WEEK_VERSION_CONFLICT');
            }
            $week->revise($progress, $adjustments);
            $this->em->persist(new GidWeeklyFollowUpRevision($week, $actor));
            return $week;
        });
    }

    public function archiveWeek(Uuid $id, User $actor, int $expectedVersion): GidWeeklyFollowUp
    {
        return $this->em->wrapInTransaction(function () use ($id, $actor, $expectedVersion): GidWeeklyFollowUp {
            $week = $this->lockedOwnedWeek($id, $actor);
            if ($week->version() !== $expectedVersion) {
                throw new \DomainException('GID_WEEK_VERSION_CONFLICT');
            }
            $week->archive();
            $this->em->persist(new GidWeeklyFollowUpRevision($week, $actor));
            return $week;
        });
    }

    private function lockedOwnedWeek(Uuid $id, User $actor): GidWeeklyFollowUp
    {
        $week = $this->em->find(GidWeeklyFollowUp::class, $id, LockMode::PESSIMISTIC_WRITE);
        if (!$week instanceof GidWeeklyFollowUp) {
            throw new \DomainException('GID_WEEK_FORBIDDEN');
        }
        $plan = $this->lockedOwnedPlan($week->plan()->id(), $actor);
        if ($plan->status() === GidLessonPlan::STATUS_ARCHIVED) {
            throw new \DomainException('GID_PLAN_ARCHIVED');
        }
        return $week;
    }

    private function lockedOwnedPlan(Uuid $planId, User $actor): GidLessonPlan
    {
        $plan = $this->em->find(GidLessonPlan::class, $planId, LockMode::PESSIMISTIC_WRITE);
        if (!$plan instanceof GidLessonPlan) {
            throw new \DomainException('GID_PLAN_NOT_FOUND_OR_FORBIDDEN');
        }
        if (!$plan->tenant()->id()->equals($actor->tenantId()) ||
            !$plan->createdBy()->id()->equals($actor->id()) ||
            !$plan->assignment()->teacher()->id()->equals($actor->id())) {
            throw new \DomainException('GID_PLAN_NOT_FOUND_OR_FORBIDDEN');
        }
        $this->assertAssignmentOwner($plan->assignment(), $actor);
        return $plan;
    }

    private function assertAssignmentOwner(TeachingAssignment $assignment, User $actor): void
    {
        if (!$this->assignmentPolicy->allows($actor, $assignment->academicGroup(), $assignment, new \DateTimeImmutable())) {
            throw new \DomainException('GID_ASSIGNMENT_NOT_AUTHORIZED');
        }
    }

    private function assertWeekDate(GidLessonPlan $plan, \DateTimeImmutable $date): void
    {
        $a = $plan->assignment();
        $year = $a->academicYear();
        foreach ([$a->startsOn(), $year->startsOn()] as $start) {
            if ($start && $date->modify('+6 days')->format('Y-m-d') < $start->format('Y-m-d')) {
                throw new \DomainException('GID_WEEK_OUTSIDE_CONTEXT');
            }
        }
        foreach ([$a->endsOn(), $year->endsOn()] as $end) {
            if ($end && $date->format('Y-m-d') > $end->format('Y-m-d')) {
                throw new \DomainException('GID_WEEK_OUTSIDE_CONTEXT');
            }
        }
    }

    private function assertExpectedVersion(GidLessonPlan $plan, int $expectedVersion): void
    {
        if ($expectedVersion < 1 || $plan->version() !== $expectedVersion) {
            throw new \DomainException('GID_PLAN_VERSION_CONFLICT');
        }
    }
}
