<?php

declare(strict_types=1);

namespace App\Academic\Application\Security;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGroup;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\TeachingAssignment;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;

final class TeacherAssignmentAccessPolicy
{
    public function allows(User $user, AcademicGroup $group, TeachingAssignment $assignment, \DateTimeImmutable $now): bool
    {
        return in_array('ROLE_TEACHER', $user->getRoles(), true)
            && $this->hasValidContext($user, $group, $assignment, $now);
    }

    /** Provisioning prerequisite only; never authorizes access to student data. */
    public function hasValidContext(User $user, AcademicGroup $group, TeachingAssignment $assignment, \DateTimeImmutable $now): bool
    {
        $tenant = $user->tenantId();
        $year = $group->academicYear();
        $subject = $assignment->subject();
        $area = $subject->subjectArea();
        $grade = $group->academicGrade();
        $shift = $group->schoolShift();
        $campus = $group->campus();
        if ($user->status() !== User::STATUS_ACTIVE
            || !in_array($user->tenant()->status(), ['ACTIVE', 'TRIAL'], true)
            || !$assignment->isActive()
            || !$assignment->teacher()->id()->equals($user->id())
            || !$assignment->academicGroup()->id()->equals($group->id())
            || !$group->isActive() || !$subject->isActive() || !$year->isActive()
            || !$area->isActive() || !$grade->isActive() || !$shift->isActive() || !$campus->isActive()) {
            return false;
        }
        foreach ([$assignment, $group, $year, $subject, $area, $grade, $shift, $campus, $campus->institution()] as $entity) {
            if (!$entity->tenant()->id()->equals($tenant)) {
                return false;
            }
        }
        $day = $now->format('Y-m-d');
        foreach ([$year->startsOn(), $assignment->startsOn()] as $start) {
            if ($start !== null && $day < $start->format('Y-m-d')) {
                return false;
            }
        }
        foreach ([$year->endsOn(), $assignment->endsOn()] as $end) {
            if ($end !== null && $day > $end->format('Y-m-d')) {
                return false;
            }
        }

        return true;
    }
}
