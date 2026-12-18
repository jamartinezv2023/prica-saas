<?php

declare(strict_types=1);

namespace App\Tests\Unit\Gid;

use App\Gid\Application\Service\ExperienceOfflineReceiptService;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class ExperienceOfflineReceiptServiceTest extends TestCase
{
    private const CONTEXT = ['tenant' => '10000000-0000-4000-8000-000000000001','author' => '10000000-0000-4000-8000-000000000002','assignment' => '10000000-0000-4000-8000-000000000003'];

    /** @param array<string,string> $override */
    private function rejection(array $override, int $expected, string $code): void
    {
        $db = $this->createMock(Connection::class);
        $db->expects(self::never())->method('transactional');
        $request = new Request([], array_replace([
            'action' => 'save',
            '_offline_operation' => '10000000-0000-4000-8000-000000000004',
            '_offline_tenant' => self::CONTEXT['tenant'],
            '_offline_author' => self::CONTEXT['author'],
        ], $override));
        $response = (new ExperienceOfflineReceiptService())->execute(
            $db,
            self::CONTEXT,
            $request,
            static function (Request $r): Response {
                throw new \LogicException('Mutation should not be reached');
            },
            static function ($row): string {
                throw new \LogicException('Revision should not be reached');
            }
        );
        self::assertSame($expected, $response->getStatusCode());
        self::assertStringContainsString($code, (string) $response->getContent());
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function testInvalidOperationCannotReachDatabase(): void
    {
        $this->rejection(['_offline_operation' => 'invalid'], 422, 'INVALID_OPERATION');
        $this->rejection(['action' => 'remove_support'], 422, 'INVALID_OPERATION');
    }

    public function testChangedSessionCannotReachDatabase(): void
    {
        $this->rejection(['_offline_author' => '10000000-0000-4000-8000-000000000005'], 403, 'SESSION_CONTEXT_CHANGED');
        $this->rejection(['_offline_tenant' => '10000000-0000-4000-8000-000000000005'], 403, 'SESSION_CONTEXT_CHANGED');
    }

    public function testClosureAndInvalidSupportCannotReachDatabase(): void
    {
        $this->rejection(['experience_status' => 'COMPLETED'], 422, 'CLOSURE_REQUIRES_ONLINE');
        $this->rejection(['action' => 'attach'], 422, 'INVALID_SUPPORT');
    }
}
