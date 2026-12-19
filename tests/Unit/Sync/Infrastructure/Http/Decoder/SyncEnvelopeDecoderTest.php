<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync\Infrastructure\Http\Decoder;

use App\Sync\Domain\Contract\SyncEnvelope;
use App\Sync\Domain\ValueObject\SyncEntityType;
use App\Sync\Domain\ValueObject\SyncOperationType;
use App\Sync\Infrastructure\Http\Decoder\SyncEnvelopeDecoder;
use PHPUnit\Framework\TestCase;

final class SyncEnvelopeDecoderTest extends TestCase
{
    private const TENANT_ID =
        '018f47a2-4f13-7a6b-8d8f-123456789001';

    private const DEVICE_ID =
        '018f47a2-4f13-7a6b-8d8f-123456789002';

    private const ENVELOPE_ID =
        '018f47a2-4f13-7a6b-8d8f-123456789003';

    private const OPERATION_ID =
        '018f47a2-4f13-7a6b-8d8f-123456789004';

    private const ENTITY_ID =
        '018f47a2-4f13-7a6b-8d8f-123456789005';

    public function testDecodesValidEnvelope(): void
    {
        $decoder = new SyncEnvelopeDecoder();

        $envelope = $decoder->decode(
            $this->validPayload()
        );

        self::assertSame(
            self::ENVELOPE_ID,
            $envelope->envelopeId()->toRfc4122()
        );

        self::assertSame(
            self::TENANT_ID,
            $envelope->tenantId()->toRfc4122()
        );

        self::assertSame(
            self::DEVICE_ID,
            $envelope->deviceId()->toRfc4122()
        );

        self::assertSame(
            1,
            $envelope->operationCount()
        );

        $operation = $envelope->operations()[0];

        self::assertSame(
            SyncEntityType::EVIDENCE,
            $operation->entityType()
        );

        self::assertSame(
            SyncOperationType::CREATE,
            $operation->operationType()
        );

        self::assertSame(
            0,
            $operation->baseVersion()
        );

        self::assertSame(
            ['title' => 'Evidencia offline'],
            $operation->payload()
        );

        self::assertNotNull(
            $envelope->clientCursor()
        );

        self::assertSame(
            'START',
            $envelope->clientCursor()->token()
        );
    }

    public function testRejectsUnsupportedProtocolVersion(): void
    {
        $payload = $this->validPayload();
        $payload['protocolVersion'] =
            SyncEnvelope::PROTOCOL_VERSION + 1;

        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->expectExceptionMessage(
            'Versión de protocolo no soportada'
        );

        (new SyncEnvelopeDecoder())->decode(
            $payload
        );
    }

    public function testRejectsInvalidEntityType(): void
    {
        $payload = $this->validPayload();
        $payload['operations'][0]['entityType'] =
            'UNKNOWN_ENTITY';

        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->expectExceptionMessage(
            'Tipo de entidad no soportado'
        );

        (new SyncEnvelopeDecoder())->decode(
            $payload
        );
    }

    public function testRejectsTenantMismatchInsideOperation(): void
    {
        $payload = $this->validPayload();

        $payload['operations'][0]['tenantId'] =
            '018f47a2-4f13-7a6b-8d8f-123456789099';

        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->expectExceptionMessage(
            'Todas las operaciones deben pertenecer al mismo tenant.'
        );

        (new SyncEnvelopeDecoder())->decode(
            $payload
        );
    }

    public function testRejectsDeviceMismatchInsideOperation(): void
    {
        $payload = $this->validPayload();

        $payload['operations'][0]['deviceId'] =
            '018f47a2-4f13-7a6b-8d8f-123456789099';

        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->expectExceptionMessage(
            'Todas las operaciones deben proceder del mismo dispositivo.'
        );

        (new SyncEnvelopeDecoder())->decode(
            $payload
        );
    }

    public function testAcceptsNullClientCursor(): void
    {
        $payload = $this->validPayload();
        $payload['clientCursor'] = null;

        $envelope = (new SyncEnvelopeDecoder())->decode(
            $payload
        );

        self::assertNull(
            $envelope->clientCursor()
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayload(): array
    {
        return [
            'protocolVersion' => 1,
            'envelopeId' => self::ENVELOPE_ID,
            'tenantId' => self::TENANT_ID,
            'deviceId' => self::DEVICE_ID,
            'clientCursor' => [
                'tenantId' => self::TENANT_ID,
                'deviceId' => self::DEVICE_ID,
                'token' => 'START',
                'issuedAt' => '2026-08-15T12:00:00.000000Z',
            ],
            'createdAt' => '2026-08-15T12:01:00.000000Z',
            'operations' => [
                [
                    'operationId' => self::OPERATION_ID,
                    'tenantId' => self::TENANT_ID,
                    'deviceId' => self::DEVICE_ID,
                    'entityType' => 'EVIDENCE',
                    'entityId' => self::ENTITY_ID,
                    'operationType' => 'CREATE',
                    'baseVersion' => 0,
                    'payload' => [
                        'title' => 'Evidencia offline',
                    ],
                    'occurredAt' =>
                        '2026-08-15T11:59:00.000000Z',
                ],
            ],
        ];
    }
}
