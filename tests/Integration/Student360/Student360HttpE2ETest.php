<?php

declare(strict_types=1);

namespace App\Tests\Integration\Student360;

use App\Tests\Support\Database\DatabaseIntegrationTestCase;

final class Student360HttpE2ETest extends DatabaseIntegrationTestCase
{
    public function testStudent360IsTenantSafeEndToEnd(): void
    {
        $context = $this->migratedDatabaseContext(
            'prica_student360_b2'
        );

        $variables = $context
            ->symfonyEnvironment()
            ->variables();

        self::assertSame(
            'test',
            $variables['APP_ENV'] ?? null
        );

        self::assertArrayHasKey(
            'DATABASE_URL',
            $variables
        );

        $databaseUrl = (string) $variables['DATABASE_URL'];

        self::assertNotSame(
            '',
            $databaseUrl
        );

        self::assertStringNotContainsString(
            'pricacom_udea_test',
            $databaseUrl
        );

        $probe =
            'tests/Integration/Student360/'
            . 'student360-http-e2e-probe.php';

        self::assertFileExists(
            $probe
        );

        $runner = $context->executor();

        $result = $runner->run(
            [
                'php',
                $probe,
            ],
            $variables
        );

        self::assertTrue(
            $result->succeeded(),
            $result->combinedOutput()
        );

        $output = trim(
            $result->standardOutput()
        );

        self::assertNotSame(
            '',
            $output
        );

        $payload = json_decode(
            $output,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        self::assertIsArray(
            $payload
        );

        foreach ([
            'STUDENT360_SAME_TENANT_HTTP_200',
            'IDENTITY_RENDERED',
            'ENROLLMENT_RENDERED',
            'ACADEMIC_CONTEXT_RENDERED',
            'TRACKING_HISTORY_RENDERED',
            'PEDAGOGICAL_HISTORY_RENDERED',
            'CROSS_TENANT_HTTP_BLOCKED',
            'EPHEMERAL_DATABASE_CONFIRMED',
            'SYNTHETIC_DATA_ONLY',
            'STUDENT360_HTTP_E2E',
        ] as $gate) {
            self::assertTrue(
                $payload[$gate] ?? false,
                sprintf(
                    'B2 gate falló: %s',
                    $gate
                )
            );
        }

        self::assertContains(
            $payload['CROSS_TENANT_HTTP_STATUS'] ?? null,
            [403, 404]
        );

        self::assertFalse(
            $payload['PERSISTENT_DATABASE_TOUCHED'] ?? true
        );

        self::assertFalse(
            $payload['REAL_DATA_USED'] ?? true
        );

        self::assertFalse(
            $payload['DEPLOYMENT_PERFORMED'] ?? true
        );
    }
}
