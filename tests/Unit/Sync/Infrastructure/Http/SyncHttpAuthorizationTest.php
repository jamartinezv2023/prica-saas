<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync\Infrastructure\Http;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Sync\Application\Port\{SyncChangeFeed, SyncOperationProcessor};
use App\Sync\Application\Result\SyncOperationResult;
use App\Sync\Application\Security\SyncTenantAccessPolicy;
use App\Sync\Application\Service\{PullSyncService, SyncEnvelopeProcessor};
use App\Sync\Domain\Contract\SyncOperation;
use App\Sync\Domain\Pull\ServerCursor;
use App\Sync\Domain\ValueObject\SyncDecisionType;
use App\Sync\Infrastructure\Http\Decoder\SyncEnvelopeDecoder;
use App\Sync\Infrastructure\Http\Mapper\SyncResultHalMapper;
use App\Sync\Infrastructure\Http\SyncController;
use App\Sync\Infrastructure\Security\AuthenticatedSyncTenant;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Uid\Uuid;

final class SyncHttpAuthorizationTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        $this->user = new User(new Tenant('sync-http-synthetic', 'School'), 'sync@example.test', 'synthetic-hash');
    }

    private function controller(SyncOperationProcessor $operations, SyncChangeFeed $feed, bool $authenticated = true): SyncController
    {
        $tokens = new TokenStorage();
        if ($authenticated) {
            $tokens->setToken(new UsernamePasswordToken($this->user, 'main', ['ROLE_USER']));
        }

        return new SyncController(new SyncEnvelopeDecoder(), new SyncEnvelopeProcessor($operations), new SyncResultHalMapper(), new PullSyncService($feed), new AuthenticatedSyncTenant($tokens), new SyncTenantAccessPolicy());
    }

    private function push(string $tenant): Request
    {
        $device = Uuid::v7()->toRfc4122();
        $payload = ['protocolVersion' => 1, 'envelopeId' => Uuid::v7()->toRfc4122(), 'tenantId' => $tenant,
            'deviceId' => $device, 'createdAt' => '2026-12-18T12:00:00.000000Z',
            'operations' => [['operationId' => Uuid::v7()->toRfc4122(), 'tenantId' => $tenant, 'deviceId' => $device,
                'entityType' => 'EVIDENCE', 'entityId' => Uuid::v7()->toRfc4122(), 'operationType' => 'CREATE',
                'baseVersion' => 0, 'payload' => ['title' => 'Synthetic evidence'], 'occurredAt' => '2026-12-18T11:59:00.000000Z']]];

        return Request::create('/api/v1/sync/push', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($payload, JSON_THROW_ON_ERROR));
    }

    /** @return array<string,mixed> */
    private function decoded(JsonResponse $response): array
    {
        $content = $response->getContent();
        self::assertIsString($content);
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    public function testAuthorizedPushExecutesExactTenantOperationAndReturnsHal(): void
    {
        $operations = $this->createMock(SyncOperationProcessor::class);
        $operations->expects(self::once())->method('process')->with(self::callback(function (SyncOperation $operation): bool {
            self::assertTrue($operation->tenantId()->equals($this->user->tenantId()));
            self::assertSame(['title' => 'Synthetic evidence'], $operation->payload());

            return true;
        }))->willReturn(new SyncOperationResult(SyncDecisionType::APPLY, null, 1));
        $feed = $this->createMock(SyncChangeFeed::class);
        $feed->expects(self::never())->method('changesAfter');
        $response = $this->controller($operations, $feed)->push($this->push($this->user->tenantId()->toRfc4122()));
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('application/hal+json', (string) $response->headers->get('Content-Type'));
        $data = $this->decoded($response);
        self::assertIsArray($links = $data['_links']);
        self::assertSame(['href' => '/api/v1/sync/push'], $links['self']);
    }

    public function testUnauthorizedPushAndPullNeverReachProcessingOrChangeFeed(): void
    {
        $operations = $this->createMock(SyncOperationProcessor::class);
        $operations->expects(self::never())->method('process');
        $feed = $this->createMock(SyncChangeFeed::class);
        $feed->expects(self::never())->method('changesAfter');
        $foreign = Uuid::v7()->toRfc4122();
        $tenant = $this->user->tenantId()->toRfc4122();
        $authenticated = $this->controller($operations, $feed);
        $anonymous = $this->controller($operations, $feed, false);
        self::assertSame(403, $authenticated->push($this->push($foreign))->getStatusCode());
        self::assertSame(401, $anonymous->push($this->push($tenant))->getStatusCode());
        self::assertSame(403, $authenticated->pull(Request::create('/api/v1/sync/pull', 'GET', ['tenantId' => $foreign]))->getStatusCode());
        self::assertSame(401, $anonymous->pull(Request::create('/api/v1/sync/pull', 'GET', ['tenantId' => $tenant]))->getStatusCode());
    }

    public function testPullValidatesCursorAndLimitBeforeReadingAndAdvertisesNextLink(): void
    {
        $operations = $this->createMock(SyncOperationProcessor::class);
        $operations->expects(self::never())->method('process');
        $feed = $this->createMock(SyncChangeFeed::class);
        $feed->expects(self::exactly(2))->method('changesAfter')->willReturnCallback(function (ServerCursor $cursor, int $limit): array {
            self::assertTrue($cursor->tenantId()->equals($this->user->tenantId()));
            self::assertContains([$cursor->position(), $limit], [[0, 100], [7, 20]]);

            return [];
        });
        $controller = $this->controller($operations, $feed);
        $tenant = $this->user->tenantId()->toRfc4122();
        foreach ([['cursor' => '-1'], ['cursor' => 'invalid'], ['limit' => '0'], ['limit' => '501']] as $invalid) {
            $response = $controller->pull(Request::create('/api/v1/sync/pull', 'GET', ['tenantId' => $tenant] + $invalid));
            self::assertSame(400, $response->getStatusCode());
            self::assertStringContainsString('application/problem+json', (string) $response->headers->get('Content-Type'));
        }
        foreach ([[0, 100, []], [7, 20, ['cursor' => '7', 'limit' => '20']]] as [$position, $limit, $params]) {
            $response = $controller->pull(Request::create('/api/v1/sync/pull', 'GET', ['tenantId' => $tenant] + $params));
            self::assertSame(200, $response->getStatusCode());
            $data = $this->decoded($response);
            self::assertSame([], $data['changes']);
            self::assertIsArray($links = $data['_links']);
            self::assertSame(['href' => '/api/v1/sync/pull?tenantId=' . $tenant . '&cursor=' . $position . '&limit=' . $limit], $links['next']);
            self::assertSame(['href' => '/api/v1/sync/push'], $links['push']);
        }
    }
}
