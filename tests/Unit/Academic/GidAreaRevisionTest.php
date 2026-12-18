<?php

declare(strict_types=1);

namespace App\Tests\Unit\Academic;

use App\Academic\Domain\ValueObject\EducationStage;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\{AcademicGrade, AcademicGroup, AcademicPeriod, AcademicYear, SchoolShift, Subject, SubjectArea, TeachingAssignment};
use App\Gid\Infrastructure\Persistence\Doctrine\Entity\GidAreaRevision;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Campus, Institution, Tenant};
use PHPUnit\Framework\TestCase;

final class GidAreaRevisionTest extends TestCase
{
    /** @return array{TeachingAssignment, TeachingAssignment, TeachingAssignment, AcademicPeriod, User} */
    private function context(): array
    {
        $tenant = new Tenant('b602-unit', 'B602 Unit');
        $institution = new Institution($tenant, 'School');
        $campus = new Campus($tenant, $institution, 'Campus 1');
        $secondCampus = new Campus($tenant, $institution, 'Campus 2');
        $year = new AcademicYear($tenant, 2026);
        $grade = new AcademicGrade($tenant, '10', 'Decimo', EducationStage::MEDIA, 10);
        $shift = new SchoolShift($tenant, $campus, 'AM', 'Morning');
        $otherShift = new SchoolShift($tenant, $secondCampus, 'AM', 'Morning');
        $group = new AcademicGroup($tenant, $year, $grade, $shift, '10-1', 'Group 1');
        $parallel = new AcademicGroup($tenant, $year, $grade, $shift, '10-2', 'Group 2');
        $foreignCampus = new AcademicGroup($tenant, $year, $grade, $otherShift, '10-3', 'Group 3');
        $area = new SubjectArea($tenant, 'SCI', 'Science');
        $subject = new Subject($tenant, $area, 'PHY', 'Physics');
        $author = new User($tenant, 'b602-unit@example.test', 'synthetic-hash');
        $period = new AcademicPeriod($tenant, $year, 1, 'First', new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-03-31'));
        return [
            new TeachingAssignment($tenant, $author, $subject, $group),
            new TeachingAssignment($tenant, $author, $subject, $parallel),
            new TeachingAssignment($tenant, $author, $subject, $foreignCampus),
            $period, $author,
        ];
    }

    /** @return array<string, string> */
    private function content(string $title): array
    {
        return ['title' => $title, 'competencies' => 'Competencies', 'outcomes' => 'Outcomes', 'criteria' => 'Criteria',
            'methodology' => 'Methodology', 'dua' => 'DUA', 'resources' => 'Resources'];
    }

    public function testRevisionIsAnImmutableSuccessorInTheSameSeries(): void
    {
        [$assignment, , , $period, $author] = $this->context();
        $first = new GidAreaRevision($assignment, $period, $author, $this->content('First'));
        $second = new GidAreaRevision($assignment, $period, $author, $this->content('Second'), $first);
        self::assertSame(1, $first->revisionNumber());
        self::assertSame(2, $second->revisionNumber());
        self::assertTrue($first->seriesId()->equals($second->seriesId()));
        self::assertFalse($first->id()->equals($second->id()));
        self::assertSame('First', $first->content()['title']);
        self::assertSame('Second', $second->content()['title']);
    }

    public function testReuseRequiresCompatibleCampusAndRevisionCannotChangeAssignment(): void
    {
        [$assignment, $parallel, $differentCampus, $period, $author] = $this->context();
        $first = new GidAreaRevision($assignment, $period, $author, $this->content('First'));
        self::assertTrue($first->compatible($parallel, $author));
        self::assertFalse($first->compatible($differentCampus, $author));
        $this->expectException(\DomainException::class);
        new GidAreaRevision($parallel, $period, $author, $this->content('Rejected'), $first);
    }
}
