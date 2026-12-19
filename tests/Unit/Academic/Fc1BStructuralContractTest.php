<?php

declare(strict_types=1);

namespace App\Tests\Unit\Academic;

use PHPUnit\Framework\TestCase;

final class Fc1BStructuralContractTest extends TestCase
{
    public function testControllersEnforceAuthenticationTenantOwnershipAndCsrf(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (['StudentController.php', 'EnrollmentController.php', 'TeachingAssignmentController.php'] as $file) {
            $text = file_get_contents($root . '/src/Controller/' . $file);
            self::assertIsString($text);
            self::assertStringContainsString("denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY')", $text);
            self::assertStringContainsString("'tenant' => \$tenant", $text);
            self::assertStringContainsString('isCsrfTokenValid', $text);
        }
    }

    public function testLifecycleAvoidsPhysicalDeleteForStudentsAndEnrollments(): void
    {
        $root = dirname(__DIR__, 3);
        $student = file_get_contents($root . '/src/Controller/StudentController.php');
        $enrollment = file_get_contents($root . '/src/Controller/EnrollmentController.php');

        self::assertStringNotContainsString('->remove($student)', (string) $student);
        self::assertStringNotContainsString('->remove($enrollment)', (string) $enrollment);
        self::assertStringContainsString('->deactivate()', (string) $student);
        self::assertStringContainsString('->withdraw()', (string) $enrollment);
    }

    public function testLegacyCsvImporterIsNotReferencedByFc1BControllers(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (['StudentController.php', 'EnrollmentController.php', 'TeachingAssignmentController.php'] as $file) {
            $text = file_get_contents($root . '/src/Controller/' . $file);
            self::assertStringNotContainsString('GroupRosterCsvImporter', (string) $text);
        }
    }
}
