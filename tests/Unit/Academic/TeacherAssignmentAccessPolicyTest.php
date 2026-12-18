<?php

declare(strict_types=1);

namespace App\Tests\Unit\Academic;

use App\Academic\Application\Security\TeacherAssignmentAccessPolicy;
use App\Academic\Domain\ValueObject\EducationStage;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\{AcademicGrade, AcademicGroup, AcademicYear, SchoolShift, Subject, SubjectArea, TeachingAssignment};
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\{Role, User, UserRole};
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Campus, Institution, Tenant};
use PHPUnit\Framework\TestCase;

final class TeacherAssignmentAccessPolicyTest extends TestCase
{
    /** @return array{User, AcademicGroup, TeachingAssignment, Campus, \DateTimeImmutable} */
    private function context(): array
    {
        $tenant = new Tenant('test-b6', 'Synthetic');
        $tenant->activate();
        $institution = new Institution($tenant, 'School');
        $campus = new Campus($tenant, $institution, 'Campus');
        $year = new AcademicYear($tenant, 2026, new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-12-31'));
        $year->activate();
        $grade = new AcademicGrade($tenant, '10', 'Grade', EducationStage::MEDIA, 10);
        $shift = new SchoolShift($tenant, $campus, 'AM', 'Morning');
        $group = new AcademicGroup($tenant, $year, $grade, $shift, '10-1', 'Group');
        $area = new SubjectArea($tenant, 'SCI', 'Science');
        $subject = new Subject($tenant, $area, 'PHY', 'Physics');
        $user = new User($tenant, 'test-b6@example.test', 'synthetic-hash');
        $user->activate();
        $assignment = new TeachingAssignment($tenant, $user, $subject, $group);
        return [$user, $group, $assignment, $campus, new \DateTimeImmutable('2026-06-15')];
    }

    public function testProvisioningIsNotAuthorization(): void
    {
        [$user, $group, $assignment, , $date] = $this->context();
        $policy = new TeacherAssignmentAccessPolicy();
        self::assertTrue($policy->hasValidContext($user, $group, $assignment, $date));
        self::assertFalse($policy->allows($user, $group, $assignment, $date));
        new UserRole($user->tenant(), $user, Role::tenant($user->tenantId(), 'ROLE_TEACHER', 'Teacher'));
        self::assertTrue($policy->allows($user, $group, $assignment, $date));
        $user->deactivate();
        self::assertFalse($policy->allows($user, $group, $assignment, $date));
    }

    public function testInactiveCampusAndAssignmentAreDenied(): void
    {
        [$user, $group, $assignment, $campus, $date] = $this->context();
        new UserRole($user->tenant(), $user, Role::tenant($user->tenantId(), 'ROLE_TEACHER', 'Teacher'));
        $policy = new TeacherAssignmentAccessPolicy();
        $campus->deactivate();
        self::assertFalse($policy->allows($user, $group, $assignment, $date));
        $campus->activate();
        $assignment->deactivate();
        self::assertFalse($policy->allows($user, $group, $assignment, $date));
        $assignment->activate();
        self::assertTrue($policy->allows($user, $group, $assignment, $date));
    }

    public function testDateAndDifferentTeacherAreDenied(): void
    {
        [$user, $group, $assignment, , $date] = $this->context();
        new UserRole($user->tenant(), $user, Role::tenant($user->tenantId(), 'ROLE_TEACHER', 'Teacher'));
        $policy = new TeacherAssignmentAccessPolicy();
        $assignment->changeDates(new \DateTimeImmutable('2026-07-01'), null);
        self::assertFalse($policy->allows($user, $group, $assignment, $date));
        $assignment->changeDates(null, null);
        $other = new User($user->tenant(), 'other-b6@example.test', 'synthetic-hash');
        $other->activate();
        new UserRole($other->tenant(), $other, Role::tenant($other->tenantId(), 'ROLE_TEACHER', 'Teacher'));
        self::assertFalse($policy->allows($other, $group, $assignment, $date));
        self::assertTrue($policy->allows($user, $group, $assignment, $date));
        self::assertFalse($policy->allows($user, $group, $assignment, new \DateTimeImmutable('2027-01-01')));
    }
}
