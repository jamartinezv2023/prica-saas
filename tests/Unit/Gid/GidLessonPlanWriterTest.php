<?php

declare(strict_types=1);

namespace App\Tests\Unit\Gid;

use App\Academic\Application\Security\TeacherAssignmentAccessPolicy;
use App\Academic\Domain\ValueObject\EducationStage;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\{AcademicGrade, AcademicGroup, AcademicYear, SchoolShift, Subject, SubjectArea, TeachingAssignment};
use App\Gid\Application\Service\GidLessonPlanWriter;
use App\Gid\Infrastructure\Persistence\Doctrine\Entity\{GidLessonPlan, GidLessonPlanRevision, GidWeeklyFollowUp, GidWeeklyFollowUpRevision};
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\{Role, User, UserRole};
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Campus, Institution, Tenant};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class GidLessonPlanWriterTest extends TestCase
{
    /** @return array{User, TeachingAssignment, \DateTimeImmutable} */
    private function context(): array
    {
        $today = new \DateTimeImmutable('today');
        $tenant = new Tenant('lesson-test', 'Synthetic');
        $tenant->activate();
        $institution = new Institution($tenant, 'School');
        $campus = new Campus($tenant, $institution, 'Campus');
        $yearNumber = (int) $today->format('Y');
        $year = new AcademicYear($tenant, $yearNumber, $today->setDate($yearNumber, 1, 1), $today->setDate($yearNumber, 12, 31));
        $year->activate();
        $grade = new AcademicGrade($tenant, '10', 'Grade', EducationStage::MEDIA, 10);
        $shift = new SchoolShift($tenant, $campus, 'AM', 'Morning');
        $group = new AcademicGroup($tenant, $year, $grade, $shift, '10-1', 'Group');
        $area = new SubjectArea($tenant, 'SCI', 'Science');
        $subject = new Subject($tenant, $area, 'PHY', 'Physics');
        $teacher = new User($tenant, 'lesson@example.test', 'synthetic-hash');
        $teacher->activate();
        new UserRole($tenant, $teacher, Role::tenant($tenant->id(), 'ROLE_TEACHER', 'Teacher'));

        return [$teacher, new TeachingAssignment($tenant, $teacher, $subject, $group), $today];
    }

    public function testLifecyclePersistsImmutableRevisionsAndRejectsStaleVersions(): void
    {
        [$teacher, $assignment] = $this->context();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::exactly(6))->method('wrapInTransaction')->willReturnCallback(static fn(callable $transaction): mixed => $transaction($em));
        $plan = null;
        $revisions = [];
        $em->expects(self::exactly(6))->method('persist')->willReturnCallback(static function (object $entity) use (&$plan, &$revisions): void {
            if ($entity instanceof GidLessonPlan) {
                $plan = $entity;
            } elseif ($entity instanceof GidLessonPlanRevision) {
                $revisions[] = $entity;
            } else {
                self::fail('Unexpected persisted type');
            }
        });
        $em->expects(self::exactly(5))->method('find')->willReturnCallback(static function (string $class, Uuid $id, LockMode $lock) use (&$plan): ?GidLessonPlan {
            self::assertSame(GidLessonPlan::class, $class);
            self::assertInstanceOf(GidLessonPlan::class, $plan);
            self::assertEquals($plan->id(), $id);
            self::assertSame(LockMode::PESSIMISTIC_WRITE, $lock);

            return $plan;
        });
        $writer = new GidLessonPlanWriter($em, new TeacherAssignmentAccessPolicy());
        $created = $writer->create($assignment, $teacher, ' Plan ', ' Objective ', ' Activity ', ' ');
        self::assertSame('Plan', $created->title());
        self::assertNull($created->assessment());
        self::assertSame(1, $created->version());
        $writer->revise($created->id(), $teacher, 1, 'Updated', 'Objective', 'Activity', 'Assessment');
        self::assertSame(2, $created->version());
        $writer->submit($created->id(), $teacher, 2);
        self::assertSame(GidLessonPlan::STATUS_SUBMITTED, $created->status());
        $writer->archive($created->id(), $teacher, 3);
        self::assertSame(GidLessonPlan::STATUS_ARCHIVED, $created->status());
        $writer->restore($created->id(), $teacher, 4);
        self::assertSame(GidLessonPlan::STATUS_SUBMITTED, $created->status());
        self::assertCount(5, $revisions);
        self::assertSame([1, 2, 3, 4, 5], array_map(static fn(GidLessonPlanRevision $r): int => $r->revisionNumber(), $revisions));
        self::assertSame('Plan', $revisions[0]->title());
        self::assertSame('Updated', $revisions[1]->title());
        self::assertSame(GidLessonPlan::STATUS_ARCHIVED, $revisions[3]->status());
        self::assertSame(GidLessonPlan::STATUS_SUBMITTED, $revisions[4]->status());
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('GID_PLAN_VERSION_CONFLICT');
        $writer->archive($created->id(), $teacher, 1);
    }

    public function testWeeklyLifecycleAndRevisionSnapshots(): void
    {
        [$teacher, $assignment, $today] = $this->context();
        $plan = new GidLessonPlan($teacher->tenant(), $assignment, $teacher, 'Plan', 'Objective', 'Activity');
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::exactly(4))->method('wrapInTransaction')->willReturnCallback(static fn(callable $transaction): mixed => $transaction($em));
        $week = null;
        $revisions = [];
        $em->expects(self::exactly(4))->method('persist')->willReturnCallback(static function (object $entity) use (&$week, &$revisions): void {
            if ($entity instanceof GidWeeklyFollowUp) {
                $week = $entity;
            } elseif ($entity instanceof GidWeeklyFollowUpRevision) {
                $revisions[] = $entity;
            } else {
                self::fail('Unexpected persisted type');
            }
        });
        $em->method('find')->willReturnCallback(static function (string $class, Uuid $id, LockMode $lock) use ($plan, &$week): GidLessonPlan|GidWeeklyFollowUp {
            self::assertSame(LockMode::PESSIMISTIC_WRITE, $lock);
            if ($class === GidLessonPlan::class) {
                self::assertEquals($plan->id(), $id);

                return $plan;
            }
            self::assertSame(GidWeeklyFollowUp::class, $class);
            self::assertInstanceOf(GidWeeklyFollowUp::class, $week);
            self::assertEquals($week->id(), $id);

            return $week;
        });
        $writer = new GidLessonPlanWriter($em, new TeacherAssignmentAccessPolicy());
        $monday = $today->modify('monday this week');
        $created = $writer->recordWeek($plan->id(), $teacher, $monday, ' Progress ');
        self::assertSame($plan, $created->plan());
        self::assertSame($teacher, $created->author());
        self::assertSame($monday->format('Y-m-d'), $created->weekStart()->format('Y-m-d'));
        self::assertSame('Progress', $created->progress());
        self::assertNull($created->adjustments());
        $writer->reviseWeek($created->id(), $teacher, 1, 'Progress 2', ' Adjustment ');
        self::assertSame('Adjustment', $created->adjustments());
        self::assertSame(2, $created->version());
        $writer->archiveWeek($created->id(), $teacher, 2);
        self::assertSame(3, $created->version());
        self::assertNotNull($created->archivedAt());
        self::assertSame([1, 2, 3], array_map(static fn(GidWeeklyFollowUpRevision $r): int => $r->revisionNumber(), $revisions));
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('GID_WEEK_VERSION_CONFLICT');
        $writer->reviseWeek($created->id(), $teacher, 1, 'Stale', null);
    }

    public function testUnauthorizedAssignmentIsRejectedBeforeTransaction(): void
    {
        [$teacher, $assignment] = $this->context();
        $assignment->deactivate();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('wrapInTransaction');
        $em->expects(self::never())->method('persist');
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('GID_ASSIGNMENT_NOT_AUTHORIZED');
        (new GidLessonPlanWriter($em, new TeacherAssignmentAccessPolicy()))->create($assignment, $teacher, 'Plan', 'Objective', 'Activity');
    }

    public function testDifferentTeacherCannotMutatePlan(): void
    {
        [$teacher, $assignment] = $this->context();
        $plan = new GidLessonPlan($teacher->tenant(), $assignment, $teacher, 'Plan', 'Objective', 'Activity');
        $other = new User($teacher->tenant(), 'other-lesson@example.test', 'synthetic-hash');
        $other->activate();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('wrapInTransaction')->willReturnCallback(static fn(callable $transaction): mixed => $transaction($em));
        $em->expects(self::once())->method('find')->with(GidLessonPlan::class, $plan->id(), LockMode::PESSIMISTIC_WRITE)->willReturn($plan);
        $em->expects(self::never())->method('persist');
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('GID_PLAN_NOT_FOUND_OR_FORBIDDEN');
        (new GidLessonPlanWriter($em, new TeacherAssignmentAccessPolicy()))->archive($plan->id(), $other, 1);
    }

    public function testOutOfYearFollowupIsRejectedBeforePersist(): void
    {
        [$teacher, $assignment, $today] = $this->context();
        $plan = new GidLessonPlan($teacher->tenant(), $assignment, $teacher, 'Plan', 'Objective', 'Activity');
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('wrapInTransaction')->willReturnCallback(static fn(callable $transaction): mixed => $transaction($em));
        $em->expects(self::once())->method('find')->with(GidLessonPlan::class, $plan->id(), LockMode::PESSIMISTIC_WRITE)->willReturn($plan);
        $em->expects(self::never())->method('persist');
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('GID_WEEK_OUTSIDE_CONTEXT');
        (new GidLessonPlanWriter($em, new TeacherAssignmentAccessPolicy()))->recordWeek($plan->id(), $teacher, $today->modify('+2 years')->modify('monday this week'), 'Outside');
    }
}
