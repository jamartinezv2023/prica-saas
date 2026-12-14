<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HealthApiContractTest extends WebTestCase
{
    public function testPublicHealthContract(): void
    {
        $client = self::createClient();
        $client->request('GET', '/api/v1/health');

        self::assertResponseStatusCodeSame(200);
        self::assertResponseHeaderSame('content-type', 'application/hal+json; charset=UTF-8');
        $content = $client->getResponse()->getContent();
        self::assertIsString($content);
        $payload = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertSame('ok', $payload['status']);
        self::assertSame('prica-saas', $payload['service']);
        self::assertSame('v1', $payload['apiVersion']);
        self::assertSame(['href' => '/api/v1/health'], $payload['_links']['self']);
    }

    public function testHealthRejectsPost(): void
    {
        $client = self::createClient();
        $client->request('POST', '/api/v1/health');

        self::assertResponseStatusCodeSame(405);
    }
}
