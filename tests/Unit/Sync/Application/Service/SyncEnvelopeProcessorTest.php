<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync\Application\Service;

use App\Sync\Application\Port\SyncOperationProcessor;
use App\Sync\Application\Result\SyncOperationResult;
use App\Sync\Application\Service\SyncEnvelopeProcessor;
use App\Sync\Domain\Contract\SyncCursor;
use App\Sync\Domain\Contract\SyncEnvelope;
use App\Sync\Domain\Contract\SyncOperation;
use App\Sync\Domain\ValueObject\SyncDecisionType;
use App\Sync\Domain\ValueObject\SyncEntityType;
use App\Sync\Domain\ValueObject\SyncOperationType;
use App\Sync\Domain\ValueObject\SyncRejectionReason;
use App\Sync\Domain\ValueObject\SyncStatus;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class SyncEnvelopeProcessorTest extends TestCase
{
    public function testProcessesOperationsInEnvelopeOrder(): void
    {
        $tenantId = Uuid::v7();
        $deviceId = Uuid::v7();

        $first = $this->operation(
            $tenantId,
            $deviceId
        );

        $second = $this->operation(
            $tenantId,
            $deviceId
        );

        $processedIds = [];

        $operationProcessor =
            new class ($processedIds) implements SyncOperationProcessor {
                /**
                 * @var list<string>
                 */
                public array $processedIds;

                /**
                 * @param list<string> $processedIds
                 */
                public function __construct(
                    array $processedIds
                ) {
                    $this->processedIds = $processedIds;
                }

                public function process(
                    SyncOperation $operation
                ): SyncOperationResult {
                    $this->processedIds[] = $operation
                        ->operationId()
                        ->toRfc4122();

                    return new SyncOperationResult(
                        SyncDecisionType::APPLY,
                        null,
                        $operation->baseVersion() + 1
                    );
                }
            };

        $envelope = new SyncEnvelope(
            Uuid::v7(),
            $tenantId,
            $deviceId,
            [
                $first,
                $second,
            ],
            null,
            new \DateTimeImmutable(
                '2026-08-12T13:00:00-05:00'
            )
        );

        $result = (new SyncEnvelopeProcessor(
            $operationProcessor
        ))->process($envelope);

        self::assertSame(
            [
                $first->operationId()->toRfc4122(),
                $second->operationId()->toRfc4122(),
            ],
            $operationProcessor->processedIds
        );

        self::assertSame(
            SyncStatus::ACCEPTED,
            $result->statusFor(
                $first->operationId()
            )
        );

        self::assertSame(
            SyncStatus::ACCEPTED,
            $result->statusFor(
                $second->operationId()
            )
        );

        self::assertSame(
            2,
            $result->acceptedCount()
        );

        self::assertSame(
            0,
            $result->rejectedCount()
        );

        self::assertSame(
            0,
            $result->conflictCount()
        );

        self::assertTrue(
            $result->cursor()->isInitial()
        );

        self::assertTrue(
            $result
                ->envelopeId()
                ->equals(
                    $envelope->envelopeId()
                )
        );
    }

    public function testMapsIdempotentRetryAsAccepted(): void
    {
        $tenantId = Uuid::v7();
        $deviceId = Uuid::v7();

        $operation = $this->operation(
            $tenantId,
            $deviceId
        );

        $operationProcessor =
            $this->processorReturning(
                new SyncOperationResult(
                    SyncDecisionType::ALREADY_PROCESSED,
                    null,
                    2
                )
            );

        $result = (new SyncEnvelopeProcessor(
            $operationProcessor
        ))->process(
            $this->envelope(
                $tenantId,
                $deviceId,
                [$operation]
            )
        );

        self::assertSame(
            SyncStatus::ACCEPTED,
            $result->statusFor(
                $operation->operationId()
            )
        );

        self::assertSame(
            1,
            $result->acceptedCount()
        );
    }

    public function testMapsOrdinaryRejectionAsRejected(): void
    {
        $tenantId = Uuid::v7();
        $deviceId = Uuid::v7();

        $operation = $this->operation(
            $tenantId,
            $deviceId
        );

        $operationProcessor =
            $this->processorReturning(
                new SyncOperationResult(
                    SyncDecisionType::REJECT,
                    SyncRejectionReason::ENTITY_NOT_FOUND,
                    0
                )
            );

        $result = (new SyncEnvelopeProcessor(
            $operationProcessor
        ))->process(
            $this->envelope(
                $tenantId,
                $deviceId,
                [$operation]
            )
        );

        self::assertSame(
            SyncStatus::REJECTED,
            $result->statusFor(
                $operation->operationId()
            )
        );

        self::assertSame(
            1,
            $result->rejectedCount()
        );

        self::assertSame(
            0,
            $result->conflictCount()
        );
    }

    public function testMapsVersionMismatchAsConflict(): void
    {
        $tenantId = Uuid::v7();
        $deviceId = Uuid::v7();

        $operation = $this->operation(
            $tenantId,
            $deviceId,
            baseVersion: 2
        );

        $operationProcessor =
            $this->processorReturning(
                new SyncOperationResult(
                    SyncDecisionType::REJECT,
                    SyncRejectionReason::VERSION_MISMATCH,
                    3
                )
            );

        $result = (new SyncEnvelopeProcessor(
            $operationProcessor
        ))->process(
            $this->envelope(
                $tenantId,
                $deviceId,
                [$operation]
            )
        );

        self::assertSame(
            SyncStatus::CONFLICT,
            $result->statusFor(
                $operation->operationId()
            )
        );

        self::assertSame(
            1,
            $result->conflictCount()
        );

        self::assertCount(
            1,
            $result->conflicts()
        );

        $conflict = $result->conflicts()[0];

        self::assertTrue(
            $conflict
                ->operationId()
                ->equals(
                    $operation->operationId()
                )
        );

        self::assertSame(
            2,
            $conflict->clientBaseVersion()
        );

        self::assertSame(
            3,
            $conflict->serverVersion()
        );
    }

    public function testPreservesClientCursor(): void
    {
        $tenantId = Uuid::v7();
        $deviceId = Uuid::v7();

        $operation = $this->operation(
            $tenantId,
            $deviceId
        );

        $cursor = new SyncCursor(
            $tenantId,
            $deviceId,
            'cursor-v1:existing',
            new \DateTimeImmutable(
                '2026-08-12T12:00:00-05:00'
            )
        );

        $result = (new SyncEnvelopeProcessor(
            $this->processorReturning(
                new SyncOperationResult(
                    SyncDecisionType::APPLY,
                    null,
                    2
                )
            )
        ))->process(
            new SyncEnvelope(
                Uuid::v7(),
                $tenantId,
                $deviceId,
                [$operation],
                $cursor,
                new \DateTimeImmutable(
                    '2026-08-12T13:00:00-05:00'
                )
            )
        );

        self::assertSame(
            'cursor-v1:existing',
            $result->cursor()->token()
        );
    }

    public function testContinuesProcessingAfterOrdinaryRejection(): void
    {
        $tenantId = Uuid::v7();
        $deviceId = Uuid::v7();

        $first = $this->operation(
            $tenantId,
            $deviceId
        );

        $second = $this->operation(
            $tenantId,
            $deviceId
        );

        $third = $this->operation(
            $tenantId,
            $deviceId
        );

        $operationProcessor =
            new class (
                $first->operationId()->toRfc4122(),
                $second->operationId()->toRfc4122(),
                $third->operationId()->toRfc4122()
            ) implements SyncOperationProcessor {
                /**
                 * @var list<string>
                 */
                public array $processedIds = [];

                public function __construct(
                    private readonly string $firstId,
                    private readonly string $secondId,
                    private readonly string $thirdId
                ) {}

                public function process(
                    SyncOperation $operation
                ): SyncOperationResult {
                    $operationId = $operation
                        ->operationId()
                        ->toRfc4122();

                    $this->processedIds[] = $operationId;

                    return match ($operationId) {
                        $this->firstId,
                        $this->thirdId
                            => new SyncOperationResult(
                                SyncDecisionType::APPLY,
                                null,
                                $operation->baseVersion() + 1
                            ),

                        $this->secondId
                            => new SyncOperationResult(
                                SyncDecisionType::REJECT,
                                SyncRejectionReason::ENTITY_NOT_FOUND,
                                0
                            ),

                        default => throw new \LogicException(
                            'Operación inesperada en la prueba.'
                        ),
                    };
                }
            };

        $result = (new SyncEnvelopeProcessor(
            $operationProcessor
        ))->process(
            $this->envelope(
                $tenantId,
                $deviceId,
                [
                    $first,
                    $second,
                    $third,
                ]
            )
        );

        self::assertSame(
            [
                $first->operationId()->toRfc4122(),
                $second->operationId()->toRfc4122(),
                $third->operationId()->toRfc4122(),
            ],
            $operationProcessor->processedIds
        );

        self::assertSame(
            SyncStatus::ACCEPTED,
            $result->statusFor(
                $first->operationId()
            )
        );

        self::assertSame(
            SyncStatus::REJECTED,
            $result->statusFor(
                $second->operationId()
            )
        );

        self::assertSame(
            SyncStatus::ACCEPTED,
            $result->statusFor(
                $third->operationId()
            )
        );

        self::assertSame(
            2,
            $result->acceptedCount()
        );

        self::assertSame(
            1,
            $result->rejectedCount()
        );

        self::assertSame(
            0,
            $result->conflictCount()
        );
    }

    private function processorReturning(
        SyncOperationResult $result
    ): SyncOperationProcessor {
        return new class ($result) implements SyncOperationProcessor {
            public function __construct(
                private readonly SyncOperationResult $result
            ) {}

            public function process(
                SyncOperation $operation
            ): SyncOperationResult {
                return $this->result;
            }
        };
    }

    /**
     * @param list<SyncOperation> $operations
     */
    private function envelope(
        Uuid $tenantId,
        Uuid $deviceId,
        array $operations
    ): SyncEnvelope {
        return new SyncEnvelope(
            Uuid::v7(),
            $tenantId,
            $deviceId,
            $operations,
            null,
            new \DateTimeImmutable(
                '2026-08-12T13:00:00-05:00'
            )
        );
    }

    private function operation(
        Uuid $tenantId,
        Uuid $deviceId,
        int $baseVersion = 1
    ): SyncOperation {
        return new SyncOperation(
            operationId: Uuid::v7(),
            tenantId: $tenantId,
            deviceId: $deviceId,
            entityType: SyncEntityType::EVIDENCE,
            entityId: Uuid::v7(),
            operationType: SyncOperationType::UPDATE,
            baseVersion: $baseVersion,
            payload: [
                'title' => 'Evidencia offline',
            ],
            occurredAt: new \DateTimeImmutable(
                '2026-08-12T12:30:00-05:00'
            )
        );
    }
}
