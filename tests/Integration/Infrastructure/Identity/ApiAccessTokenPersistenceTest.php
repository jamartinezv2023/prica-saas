<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Identity;

use App\Tests\Support\Database\DatabaseIntegrationTestCase;

final class ApiAccessTokenPersistenceTest extends
    DatabaseIntegrationTestCase
{
    public function testPersistsAndReloadsOpaqueTokenSecurely(): void
    {
        $context = $this->migratedDatabaseContext(
            'prica_api_access_token'
        );

        $runner = $context->executor();

        $result = $runner->run(
            [
                'php',
                'tests/Integration/Infrastructure/Identity/'
                    . 'api-access-token-persistence-probe.php',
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
            $payload['repositoryRoundTrip'] ?? null
        );

        self::assertSame(
            true,
            $payload['unknownHashRejected'] ?? null
        );

        self::assertSame(
            true,
            $payload['userRelationPreserved'] ?? null
        );

        self::assertSame(
            true,
            $payload['hashPersisted'] ?? null
        );

        self::assertSame(
            true,
            $payload['plainTokenAbsent'] ?? null
        );

        self::assertSame(
            true,
            $payload['physicalUserMatches'] ?? null
        );

        self::assertSame(
            64,
            $payload['hashLength'] ?? null
        );

        self::assertIsString(
            $payload['tokenId'] ?? null
        );

        self::assertNotSame(
            '',
            $payload['tokenId']
        );

        self::assertIsString(
            $payload['userId'] ?? null
        );

        self::assertNotSame(
            '',
            $payload['userId']
        );
    }
}
