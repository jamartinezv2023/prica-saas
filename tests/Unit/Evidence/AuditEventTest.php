<?php

declare(strict_types=1);

namespace App\Tests\Unit\Evidence;

use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\AuditEvent;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class AuditEventTest extends TestCase
{
    public function testCreaEventoCompleto(): void
    {
        $tenantId = Uuid::v7();
        $userId = Uuid::v7();
        $createdAt = new \DateTimeImmutable(
            '2026-08-04 17:00:00'
        );

        $event = new AuditEvent(
            eventCode: 'EVIDENCE.CREATED',
            tenantId: $tenantId,
            userId: $userId,
            resourceType: 'evidence',
            resourceId: '019abcdef',
            ipAddress: '192.168.1.20',
            userAgent: 'PHPUnit',
            details: ['status' => 'REGISTERED'],
            createdAt: $createdAt
        );

        self::assertNull($event->id());
        self::assertSame($tenantId, $event->tenantId());
        self::assertSame($userId, $event->userId());
        self::assertSame(
            'EVIDENCE.CREATED',
            $event->eventCode()
        );
        self::assertSame(
            'evidence',
            $event->resourceType()
        );
        self::assertSame(
            '019abcdef',
            $event->resourceId()
        );
        self::assertSame(
            '192.168.1.20',
            $event->ipAddress()
        );
        self::assertSame(
            ['status' => 'REGISTERED'],
            $event->details()
        );
        self::assertSame($createdAt, $event->createdAt());
    }

    public function testPermiteEventoSinContextoOpcional(): void
    {
        $event = new AuditEvent('SYSTEM.STARTED');

        self::assertNull($event->tenantId());
        self::assertNull($event->userId());
        self::assertNull($event->resourceType());
        self::assertNull($event->resourceId());
        self::assertNull($event->ipAddress());
        self::assertNull($event->userAgent());
        self::assertNull($event->details());
    }

    public function testNormalizaTextosOpcionalesVacios(): void
    {
        $event = new AuditEvent(
            eventCode: 'SYSTEM.EVENT',
            resourceType: '  ',
            resourceId: '',
            userAgent: ' '
        );

        self::assertNull($event->resourceType());
        self::assertNull($event->resourceId());
        self::assertNull($event->userAgent());
    }

    public function testAceptaIpv6(): void
    {
        $event = new AuditEvent(
            eventCode: 'LOGIN.SUCCESS',
            ipAddress: '2001:db8::1'
        );

        self::assertSame(
            '2001:db8::1',
            $event->ipAddress()
        );
    }

    public function testRechazaCodigoVacio(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        new AuditEvent('   ');
    }

    public function testRechazaIpInvalida(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        new AuditEvent(
            eventCode: 'LOGIN.FAILED',
            ipAddress: '999.999.999.999'
        );
    }

    public function testPermiteReemplazarDetalles(): void
    {
        $event = new AuditEvent(
            'EVIDENCE.UPDATED',
            details: ['version' => 1]
        );

        $event->replaceDetails([
            'version' => 2,
            'field' => 'title',
        ]);

        self::assertSame(
            [
                'version' => 2,
                'field' => 'title',
            ],
            $event->details()
        );
    }
}
