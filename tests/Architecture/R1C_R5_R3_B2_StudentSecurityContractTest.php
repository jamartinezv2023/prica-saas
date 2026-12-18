<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;

final class R1C_R5_R3_B2_StudentSecurityContractTest extends TestCase
{
    private string $controller;

    protected function setUp(): void
    {
        $root = dirname(__DIR__, 2);
        $controller = file_get_contents(
            $root . '/src/Controller/StudentController.php'
        );

        self::assertIsString($controller);

        $this->controller = $controller;
    }

    public function testStudentLookupIsScopedByUuidAndTenant(): void
    {
        self::assertStringContainsString(
            'private function ownedStudent(',
            $this->controller
        );

        self::assertStringContainsString(
            'Uuid::fromString($id)',
            $this->controller
        );

        self::assertMatchesRegularExpression(
            '/findOneBy\s*\(\s*\[\s*' .
            '\'id\'\s*=>\s*\$uuid\s*,\s*' .
            '\'tenant\'\s*=>\s*\$tenant\s*,?\s*' .
            '\]\s*\)/s',
            $this->controller
        );

        self::assertStringContainsString(
            "createNotFoundException('Estudiante no encontrado.')",
            $this->controller
        );
    }

    public function testStudentEndpointsReuseOwnedStudentGuard(): void
    {
        self::assertMatchesRegularExpression(
            '/function\s+show\s*\([^)]*\).*?' .
            '\$this->ownedStudent\(\$id,\s*\$em,\s*\$tenant\)/s',
            $this->controller
        );

        self::assertMatchesRegularExpression(
            '/function\s+edit\s*\([^)]*\).*?' .
            '\$this->ownedStudent\(\$id,\s*\$em,\s*\$tenant\)/s',
            $this->controller
        );

        self::assertMatchesRegularExpression(
            '/function\s+status\s*\([^)]*\).*?' .
            '\$this->ownedStudent\(\$id,\s*\$em,\s*\$tenant\)/s',
            $this->controller
        );
    }

    public function testMutatingStudentEndpointsRequireCsrf(): void
    {
        self::assertStringContainsString(
            "\$this->assertCsrf(\$request, 'student_create');",
            $this->controller
        );

        self::assertStringContainsString(
            "'student_edit_' . \$student->id()->toRfc4122()",
            $this->controller
        );

        self::assertStringContainsString(
            "'student_status_' . \$student->id()->toRfc4122()",
            $this->controller
        );

        self::assertStringContainsString(
            'isCsrfTokenValid(',
            $this->controller
        );

        self::assertStringContainsString(
            "createAccessDeniedException('Token CSRF inválido.')",
            $this->controller
        );
    }

    public function testStudentShowRemainsReadOnly(): void
    {
        self::assertStringContainsString(
            "#[Route('/{id}', name: 'app_student_show', methods: ['GET'])]",
            $this->controller
        );
    }
}
