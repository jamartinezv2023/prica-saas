<?php

declare(strict_types=1);

namespace App\Tests\Unit\Academic;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Student;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use PHPUnit\Framework\TestCase;

final class StudentProfileStatusSeparationTest extends TestCase
{
    public function testNewStudentIsActive(): void
    {
        self::assertTrue($this->student()->isActive());
    }

    public function testEditingInactiveStudentDoesNotReactivate(): void
    {
        $student = $this->student();
        $student->deactivate();
        $student->updateProfile('Nuevo', 'Apellido', 'TI', '123456', 'nuevo@example.org');
        self::assertFalse($student->isActive());
        self::assertSame('Nuevo', $student->firstNames());
    }

    public function testEditingActiveStudentDoesNotDeactivate(): void
    {
        $student = $this->student();
        $student->updateProfile('Nuevo', 'Apellido', null, null, null);
        self::assertTrue($student->isActive());
    }

    public function testExplicitActivationStillWorks(): void
    {
        $student = $this->student();
        $student->deactivate();
        $student->activate();
        self::assertTrue($student->isActive());
    }

    private function student(): Student
    {
        return new Student(new Tenant('prica-profile-test', 'Institucion de prueba'), 'S-001', 'Ana', 'Perez');
    }
}
