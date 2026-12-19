<?php

declare(strict_types=1);

namespace App\Tests\Unit\Tracking;

use App\Academic\Application\Security\TeacherAssignmentAccessPolicy;
use App\Academic\Domain\ValueObject\EducationStage;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\{AcademicGrade, AcademicGroup, AcademicPeriod, AcademicYear, Enrollment, SchoolShift, Student, Subject, SubjectArea, TeachingAssignment};
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\{Evidence, EvidenceAcademicContext};
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\{Role, User, UserRole};
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Campus, Institution, Tenant};
use App\Tracking\Application\Query\TeacherEnvironmentalContext;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;

final class TeacherEnvironmentalContextTest extends TestCase
{
    public function testAuthorizedTupleAndEvidenceAreDerivedFromRealAcademicEntities(): void
    {
        $tenant = new Tenant('context-test', 'Synthetic');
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
        $user = new User($tenant, 'context@example.test', 'synthetic-hash');
        $user->activate();
        new UserRole($tenant, $user, Role::tenant($tenant->id(), 'ROLE_TEACHER', 'Teacher'));
        $assignment = new TeachingAssignment($tenant, $user, $subject, $group);
        $assignment->changeDates(new \DateTimeImmutable('2026-02-01'), null);
        $otherTeacher = new User($tenant, 'other@example.test', 'synthetic-hash');
        $otherTeacher->activate();
        $otherAssignment = new TeachingAssignment($tenant, $otherTeacher, $subject, $group);
        $today = new \DateTimeImmutable('2026-06-15');
        $student = new Student($tenant, 'DEMO-01', 'Student', 'Alpha');
        $peer = new Student($tenant, 'DEMO-02', 'Student', 'Beta');
        $inactive = new Student($tenant, 'DEMO-03', 'Student', 'Inactive');
        $inactive->deactivate();
        $future = new Student($tenant, 'DEMO-04', 'Student', 'Future');
        $enrollment = new Enrollment($tenant, $student, $group, new \DateTimeImmutable('2026-03-01'));
        $peerEnrollment = new Enrollment($tenant, $peer, $group, new \DateTimeImmutable('2026-03-01'));
        $inactiveEnrollment = new Enrollment($tenant, $inactive, $group, new \DateTimeImmutable('2026-03-01'));
        $futureEnrollment = new Enrollment($tenant, $future, $group, new \DateTimeImmutable('2026-07-01'));
        $period = new AcademicPeriod($tenant, $year, 1, 'Period', new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-06-30'));
        $groupEvidence = new Evidence($tenant, $user, $campus, $period, $area, 'Group evidence', null, $today);
        $individualEvidence = new Evidence($tenant, $user, $campus, $period, $area, 'Individual evidence', null, $today);
        $individualEvidence->makePrivate();
        $privateOther = new Evidence($tenant, $otherTeacher, $campus, $period, $area, 'Private other', null, $today);
        $privateOther->makePrivate();
        $contexts = [
            new EvidenceAcademicContext($groupEvidence, $tenant, $group, $subject),
            new EvidenceAcademicContext($individualEvidence, $tenant, $group, $subject, $enrollment),
            new EvidenceAcademicContext($privateOther, $tenant, $group, $subject),
        ];
        $assignments = $this->createMock(EntityRepository::class);
        $assignments->expects(self::once())->method('findBy')
            ->with(['tenant' => $tenant, 'teacher' => $user, 'active' => true])
            ->willReturn([$assignment, $otherAssignment]);
        $enrollments = $this->createMock(EntityRepository::class);
        $enrollments->expects(self::once())->method('findBy')
            ->with(['tenant' => $tenant, 'academicGroup' => $group, 'status' => Enrollment::STATUS_ACTIVE])
            ->willReturn([$enrollment, $peerEnrollment, $inactiveEnrollment, $futureEnrollment]);
        $evidence = $this->createMock(EntityRepository::class);
        $evidence->expects(self::once())->method('findBy')
            ->with(['tenant' => $tenant, 'academicGroup' => $group, 'subject' => $subject])
            ->willReturn($contexts);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(static fn(string $class): EntityRepository => match ($class) {
            TeachingAssignment::class => $assignments,
            Enrollment::class => $enrollments,
            EvidenceAcademicContext::class => $evidence,
            default => throw new \RuntimeException('Unexpected repository'),
        });
        $service = new TeacherEnvironmentalContext(new TeacherAssignmentAccessPolicy());
        $data = $service->build($em, $user, $today);
        $g = $group->id()->toRfc4122();
        $s = $subject->id()->toRfc4122();
        $i = $student->id()->toRfc4122();
        $p = $peer->id()->toRfc4122();
        $eg = $groupEvidence->id()->toRfc4122();
        $ei = $individualEvidence->id()->toRfc4122();
        self::assertSame([$g], array_keys($data['groups']));
        self::assertSame([$assignment], $data['assignments'][$g][$s]);
        self::assertSame([$i, $p], array_keys($data['students']));
        self::assertSame([$eg, $ei], array_keys($data['evidences']));
        self::assertTrue($data['evidenceScope'][$eg][$g][$s][$i]);
        self::assertTrue($data['evidenceScope'][$eg][$g][$s][$p]);
        self::assertTrue($data['evidenceScope'][$ei][$g][$s][$i]);
        self::assertArrayNotHasKey($p, $data['evidenceScope'][$ei][$g][$s]);
        self::assertTrue($service->allowsRegistration($data, $user, $g, $s, $i, $today, $today));
        self::assertFalse($service->allowsRegistration($data, $user, $g, $s, $i, new \DateTimeImmutable('2026-06-16'), $today));
        self::assertFalse($service->allowsRegistration($data, $user, $g, $s, $i, new \DateTimeImmutable('2026-02-28'), $today));
        self::assertFalse($service->allowsRegistration($data, $user, $g, $s, $future->id()->toRfc4122(), $today, $today));
        self::assertFalse($service->allowsRegistration($data, $otherTeacher, $g, $s, $i, $today, $today));
    }
}
