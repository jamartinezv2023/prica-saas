<?php

declare(strict_types=1);

namespace App\Tests\Unit\Academic\Application\Import;

use App\Academic\Application\Import\GroupRosterCsvContract;
use App\Academic\Application\Import\GroupRosterCsvImporter;
use App\Academic\Domain\ValueObject\EducationStage;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGrade;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGroup;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicYear;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Enrollment;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\SchoolShift;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Student;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Campus;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Institution;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class GroupRosterCsvImporterBehaviorTest extends TestCase
{
    /** @var list<string> */
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        parent::tearDown();
    }

    private function group(Tenant $tenant): AcademicGroup
    {
        $institution = new Institution($tenant, 'Institucion de prueba');
        $campus = new Campus($tenant, $institution, 'Sede de prueba');
        $shift = new SchoolShift($tenant, $campus, 'AM', 'Manana');
        $year = new AcademicYear($tenant, 2026);
        $grade = new AcademicGrade($tenant, '10', 'Decimo', EducationStage::MEDIA, 10);
        return new AcademicGroup($tenant, $year, $grade, $shift, '10-1', 'Grupo 10-1');
    }

    private function csv(string ...$rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'prica_r18_');
        self::assertIsString($path);
        $this->temporaryFiles[] = $path;
        $content = GroupRosterCsvContract::headerLine() . "\r\n" . implode("\r\n", $rows) . "\r\n";
        self::assertNotFalse(file_put_contents($path, $content));
        return new UploadedFile($path, 'roster.csv', 'text/csv', null, true);
    }

    private function row(string $code = 'EST-1', string $document = '1001'): string
    {
        return $code . ',TI,' . $document . ',Ana,Perez,ana@example.edu.co';
    }

    /** @return array{GroupRosterCsvImporter, EntityManagerInterface&MockObject, Connection&MockObject, EntityRepository<Student>&MockObject, EntityRepository<Enrollment>&MockObject} */
    private function importer(?Student $student, ?Enrollment $enrollment): array
    {
        /** @var EntityRepository<Student>&MockObject $students */
        $students = $this->createMock(EntityRepository::class);
        /** @var EntityRepository<Enrollment>&MockObject $enrollments */
        $enrollments = $this->createMock(EntityRepository::class);
        $students->method('findOneBy')->willReturn($student);
        $enrollments->method('findOneBy')->willReturn($enrollment);
        $connection = $this->createMock(Connection::class);
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->method('getRepository')->willReturnCallback(
            /** @return EntityRepository<Student>|EntityRepository<Enrollment> */
            static function (string $class) use ($students, $enrollments): EntityRepository {
                return match ($class) {
                    Student::class => $students,
                    Enrollment::class => $enrollments,
                    default => throw new \LogicException('Unexpected repository: ' . $class),
                };
            }
        );
        $manager->method('getConnection')->willReturn($connection);
        return [new GroupRosterCsvImporter($manager), $manager, $connection, $students, $enrollments];
    }

    public function testNewStudentAndEnrollmentAreCreatedInOneTransaction(): void
    {
        $tenant = new Tenant('test-r18-new', 'Test R18');
        $group = $this->group($tenant);
        [$importer, $manager, $connection] = $this->importer(null, null);
        $connection->expects(self::once())->method('beginTransaction');
        $connection->expects(self::once())->method('commit');
        $connection->expects(self::never())->method('rollBack');
        $manager->expects(self::exactly(2))->method('persist');
        $manager->expects(self::once())->method('flush');
        $manager->expects(self::never())->method('clear');
        self::assertSame([
            'processed' => 1,
            'created_students' => 1,
            'updated_students' => 0,
            'created_enrollments' => 1,
            'existing_enrollments' => 0,
        ], $importer->import($this->csv($this->row()), $tenant, $group));
    }

    public function testExistingActiveEnrollmentIsPreservedWithoutDuplication(): void
    {
        $tenant = new Tenant('test-r18-active', 'Test R18');
        $group = $this->group($tenant);
        $student = new Student($tenant, 'EST-1', 'Ana', 'Perez', 'TI', '1001', 'ana@example.edu.co');
        $enrollment = new Enrollment($tenant, $student, $group);
        [$importer, $manager, $connection] = $this->importer($student, $enrollment);
        $manager->expects(self::never())->method('persist');
        $manager->expects(self::once())->method('flush');
        $connection->expects(self::once())->method('commit');
        $result = $importer->import($this->csv($this->row()), $tenant, $group);
        self::assertSame(1, $result['existing_enrollments']);
        self::assertSame(0, $result['created_enrollments']);
        self::assertSame(Enrollment::STATUS_ACTIVE, $enrollment->status());
    }

    #[DataProvider('inactiveStates')]
    public function testInactiveEnrollmentIsRejectedAndRollbackInvoked(string $status): void
    {
        $tenant = new Tenant('test-r18-inactive', 'Test R18');
        $group = $this->group($tenant);
        $student = new Student($tenant, 'EST-1', 'Ana', 'Perez', 'TI', '1001', 'ana@example.edu.co');
        $enrollment = new Enrollment($tenant, $student, $group);
        if ($status === Enrollment::STATUS_WITHDRAWN) {
            $enrollment->withdraw();
        } else {
            // Only a test fixture: the domain entity has no public transfer transition.
            $property = new \ReflectionProperty(Enrollment::class, 'status');
            $property->setValue($enrollment, Enrollment::STATUS_TRANSFERRED);
        }
        [$importer, $manager, $connection] = $this->importer($student, $enrollment);
        $connection->expects(self::once())->method('beginTransaction');
        $connection->expects(self::once())->method('rollBack');
        $connection->expects(self::never())->method('commit');
        $manager->expects(self::never())->method('flush');
        $manager->expects(self::once())->method('clear');
        try {
            $importer->import($this->csv($this->row()), $tenant, $group);
            self::fail('An inactive enrollment was accepted');
        } catch (\DomainException $exception) {
            self::assertStringContainsString('no puede reactivarse', $exception->getMessage());
        }
        self::assertSame($status, $enrollment->status());
    }

    /** @return iterable<string, array{string}> */
    public static function inactiveStates(): iterable
    {
        yield 'withdrawn' => [Enrollment::STATUS_WITHDRAWN];
        yield 'transferred' => [Enrollment::STATUS_TRANSFERRED];
    }

    public function testDocumentConflictTriggersRollbackWithoutFlush(): void
    {
        $tenant = new Tenant('test-r18-identity', 'Test R18');
        $group = $this->group($tenant);
        $student = new Student($tenant, 'EST-1', 'Ana', 'Perez', 'TI', '1001');
        [$importer, $manager, $connection] = $this->importer($student, null);
        $connection->expects(self::once())->method('rollBack');
        $manager->expects(self::once())->method('clear');
        $manager->expects(self::never())->method('flush');
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Conflicto de identidad');
        $importer->import($this->csv($this->row('EST-1', 'DIFFERENT')), $tenant, $group);
    }

    public function testCrossTenantGroupIsRejectedBeforeRepositoryAccess(): void
    {
        $tenant = new Tenant('test-r18-tenant-a', 'Tenant A');
        $other = new Tenant('test-r18-tenant-b', 'Tenant B');
        $group = $this->group($other);
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects(self::never())->method('getRepository');
        $manager->expects(self::never())->method('getConnection');
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('no pertenece');
        (new GroupRosterCsvImporter($manager))->import($this->csv($this->row()), $tenant, $group);
    }

    public function testMalformedRowIsRejectedBeforeTransaction(): void
    {
        $tenant = new Tenant('test-r4-malformed', 'Test R4');
        $group = $this->group($tenant);
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects(self::never())->method('getConnection');
        $manager->expects(self::never())->method('persist');
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('columnas');
        (new GroupRosterCsvImporter($manager))->import($this->csv('EST-1,TI'), $tenant, $group);
    }

    public function testPreviewDoesNotWriteOrStartTransaction(): void
    {
        $tenant = new Tenant('test-r18-preview', 'Test R18');
        $group = $this->group($tenant);
        [$importer, $manager] = $this->importer(null, null);
        $manager->expects(self::never())->method('persist');
        $manager->expects(self::never())->method('flush');
        $manager->expects(self::never())->method('getConnection');
        $result = $importer->preview($this->csv($this->row()), $tenant, $group);
        self::assertSame(1, $result['processed']);
        self::assertSame(1, $result['new_students']);
        self::assertSame(1, $result['new_enrollments']);
        self::assertSame('create', $result['rows'][0]['student_action']);
    }
}
