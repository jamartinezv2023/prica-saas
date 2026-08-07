<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Domain;

use App\Tests\Support\Database\CommandRunner;
use App\Tests\Support\Database\DatabaseIntegrationTestCase;

final class DomainPersistenceFlowTest extends
    DatabaseIntegrationTestCase
{
    public function testPersistsClearsAndReloadsCompleteDomainGraph(): void
    {
        $context = $this->migratedDatabaseContext(
            'prica_domain_flow'
        );

        $runner = new CommandRunner();

        $result = $runner->run(
            [
                'php',
                'tests/Integration/Infrastructure/Domain/'
                    . 'domain-persistence-probe.php',
            ],
            $context
                ->symfonyEnvironment()
                ->variables()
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

        self::assertSame(
            true,
            $payload['graphReloaded'] ?? null
        );

        self::assertSame(
            true,
            $payload['multitenantGuard'] ?? null
        );

        self::assertSame(
            true,
            $payload['foreignKeyGuard'] ?? null
        );

        foreach (
            [
                'tenantId',
                'institutionId',
                'campusId',
                'personId',
                'userId',
                'academicYearId',
                'academicPeriodId',
                'subjectAreaId',
                'evidenceId',
                'evidenceFileId',
            ] as $identifier
        ) {
            self::assertIsString(
                $payload[$identifier] ?? null,
                sprintf(
                    'Falta el identificador %s.',
                    $identifier
                )
            );

            self::assertNotSame(
                '',
                $payload[$identifier],
                sprintf(
                    'El identificador %s está vacío.',
                    $identifier
                )
            );
        }

        self::assertIsInt(
            $payload['auditEventId'] ?? null
        );

        self::assertGreaterThan(
            0,
            $payload['auditEventId']
        );

        self::assertSame(
            'Experimento de movimiento parabólico',
            $payload['evidenceTitle'] ?? null
        );

        self::assertSame(
            'DOCUMENTO',
            $payload['fileCategory'] ?? null
        );

        self::assertSame(
            'EVIDENCE.CREATED',
            $payload['auditCode'] ?? null
        );
    }
}
