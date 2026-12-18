<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;

final class R1C_R5_R3_B1_Student360ArchitectureTest extends TestCase
{
    public function testStudent360KeepsAcademicContextDerivedAndTenantScoped(): void
    {
        $root = dirname(__DIR__, 2);
        $controller = file_get_contents($root . '/src/Controller/StudentController.php');
        $student = file_get_contents($root . '/src/Academic/Infrastructure/Persistence/Doctrine/Entity/Student.php');
        $show = file_get_contents($root . '/templates/student/show.html.twig');

        self::assertIsString($controller);
        self::assertIsString($student);
        self::assertIsString($show);

        self::assertStringContainsString("name: 'app_student_show'", $controller);
        self::assertStringContainsString("'tenant' => " . '$tenant', $controller);
        self::assertStringContainsString('private readonly PedagogicalHistory $pedagogicalHistory', $controller);
        self::assertStringContainsString('$tenant->id()->toRfc4122()', $controller);
        self::assertStringContainsString('$student->id()->toRfc4122()', $controller);
        self::assertStringContainsString('PersonDocumentType::choices()', $controller);
        self::assertStringContainsString('PersonDocumentType::tryFrom', $controller);

        self::assertStringNotContainsString("name: 'academic_year'", $student);
        self::assertStringNotContainsString("name: 'academic_grade'", $student);
        self::assertStringNotContainsString("name: 'campus'", $student);
        self::assertStringNotContainsString("name: 'school_shift'", $student);

        self::assertStringContainsString('Enrollment → AcademicGroup', $show);
        self::assertStringContainsString('pedagogicalHistory|length', $show);
        self::assertStringContainsString('aria-labelledby="identity-heading"', $show);
        self::assertStringContainsString('aria-labelledby="enrollment-heading"', $show);
    }
}
