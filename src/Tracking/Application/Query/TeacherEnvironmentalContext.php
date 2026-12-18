<?php

declare(strict_types=1);

namespace App\Tracking\Application\Query;

use App\Academic\Application\Security\TeacherAssignmentAccessPolicy;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGroup;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Enrollment;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Student;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Subject;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\TeachingAssignment;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\Evidence;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\EvidenceAcademicContext;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Derive all choices from the authenticated teacher, never from submitted identifiers.
 *
 * @phpstan-type TeacherScope array<string,array{subjects:list<string>,students:list<string>}>
 * @phpstan-type EvidenceScope array<string,array<string,array<string,array<string,true>>>>
 * @phpstan-type TeacherContext array{groups:array<string,AcademicGroup>,subjects:array<string,Subject>,students:array<string,Student>,assignments:array<string,array<string,list<TeachingAssignment>>>,enrollments:array<string,array<string,Enrollment>>,evidences:array<string,Evidence>,evidenceScope:EvidenceScope,scope:TeacherScope}
 */
final readonly class TeacherEnvironmentalContext
{
    public function __construct(private TeacherAssignmentAccessPolicy $policy) {}

    /** @return TeacherContext */
    public function build(EntityManagerInterface $em, User $user, \DateTimeImmutable $today): array
    {
        $tenant = $user->tenant();
        $data = ['groups' => [], 'subjects' => [], 'students' => [], 'assignments' => [], 'enrollments' => [], 'evidences' => [], 'evidenceScope' => [], 'scope' => []];
        foreach ($em->getRepository(TeachingAssignment::class)->findBy([
            'tenant' => $tenant, 'teacher' => $user, 'active' => true,
        ]) as $assignment) {
            $group = $assignment->academicGroup();
            if (!$this->policy->allows($user, $group, $assignment, $today)) {
                continue;
            }
            $subject = $assignment->subject();
            $g = $group->id()->toRfc4122();
            $s = $subject->id()->toRfc4122();
            $data['groups'][$g] = $group;
            $data['subjects'][$s] = $subject;
            $data['assignments'][$g][$s][] = $assignment;
        }
        foreach ($data['groups'] as $g => $group) {
            foreach ($em->getRepository(Enrollment::class)->findBy([
                'tenant' => $tenant, 'academicGroup' => $group, 'status' => Enrollment::STATUS_ACTIVE,
            ]) as $enrollment) {
                $student = $enrollment->student();
                if (!$enrollment->tenant()->id()->equals($tenant->id())
                    || !$enrollment->academicGroup()->id()->equals($group->id())
                    || !$student->tenant()->id()->equals($tenant->id())
                    || !$student->isActive() || $enrollment->status() !== Enrollment::STATUS_ACTIVE
                    || $enrollment->enrolledOn() > $today) {
                    continue;
                }
                $i = $student->id()->toRfc4122();
                $data['students'][$i] = $student;
                $data['enrollments'][$g][$i] = $enrollment;
            }
            $data['scope'][$g] = [
                'subjects' => array_keys($data['assignments'][$g]),
                'students' => array_keys($data['enrollments'][$g] ?? []),
            ];
            foreach ($data['assignments'][$g] as $s => $assignments) {
                foreach ($em->getRepository(EvidenceAcademicContext::class)->findBy([
                    'tenant' => $tenant, 'academicGroup' => $group, 'subject' => $data['subjects'][$s],
                ]) as $context) {
                    $evidence = $context->evidence();
                    $e = $evidence->id()->toRfc4122();
                    foreach ($data['enrollments'][$g] ?? [] as $i => $enrollment) {
                        if ($this->evidenceMatches($context, $user, $group, $data['subjects'][$s], $enrollment)) {
                            $data['evidences'][$e] = $evidence;
                            $data['evidenceScope'][$e][$g][$s][$i] = true;
                        }
                    }
                }
            }
        }
        uasort($data['groups'], static fn(AcademicGroup $a, AcademicGroup $b): int => strcasecmp($a->name(), $b->name()));
        uasort($data['subjects'], static fn(Subject $a, Subject $b): int => strcasecmp($a->name(), $b->name()));
        uasort($data['students'], static fn(Student $a, Student $b): int => strcasecmp($a->fullName(), $b->fullName()));
        uasort($data['evidences'], static fn(Evidence $a, Evidence $b): int => strcasecmp($a->title(), $b->title()));
        return $data;
    }

    /** @param TeacherScope $scope */
    public static function allowsTuple(array $scope, string $group, string $subject, string $student): bool
    {
        return in_array($subject, $scope[$group]['subjects'] ?? [], true)
            && in_array($student, $scope[$group]['students'] ?? [], true);
    }

    /** @param TeacherContext $data */
    public function allowsRegistration(array $data, User $user, string $group, string $subject, string $student, \DateTimeImmutable $date, \DateTimeImmutable $today): bool
    {
        if (!self::allowsTuple($data['scope'], $group, $subject, $student) || $date > $today
            || $data['enrollments'][$group][$student]->enrolledOn() > $date) {
            return false;
        }
        foreach ($data['assignments'][$group][$subject] as $assignment) {
            if ($this->policy->allows($user, $data['groups'][$group], $assignment, $date)) {
                return true;
            }
        }
        return false;
    }

    private function evidenceMatches(EvidenceAcademicContext $context, User $user, AcademicGroup $group, Subject $subject, Enrollment $enrollment): bool
    {
        $e = $context->evidence();
        $tenant = $user->tenantId();
        $period = $e->academicPeriod();
        $individual = $context->enrollment();
        if (!$context->tenant()->id()->equals($tenant)
            || !$e->tenantId()->equals($tenant)
            || !$period->tenant()->id()->equals($tenant)
            || !$e->campus()->tenant()->id()->equals($tenant)
            || !$e->area()->tenant()->id()->equals($tenant)
            || !$e->author()->tenantId()->equals($tenant)
            || !$context->academicGroup()?->id()->equals($group->id())
            || !$context->subject()?->id()->equals($subject->id())
            || !$e->campus()->id()->equals($group->campus()->id())
            || !$period->academicYear()->id()->equals($group->academicYear()->id())
            || !$e->area()->id()->equals($subject->subjectArea()->id())
            || !($e->isRegistered() || $e->isInReview() || $e->isValidated())
            || !($e->isInstitutional() || ($e->isPrivate() && $e->authorUserId()->equals($user->id())))) {
            return false;
        }
        return $individual === null || (
            $individual->tenant()->id()->equals($tenant)
            && $individual->id()->equals($enrollment->id())
            && $individual->academicGroup()->id()->equals($group->id())
            && $individual->student()->id()->equals($enrollment->student()->id())
        );
    }
}
