<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync\Application\Service;

use App\Sync\Application\Port\SyncEntityGateway;
use App\Sync\Application\Port\SyncJournalWriter;
use App\Sync\Application\Port\SyncTransactionManager;
use App\Sync\Application\Service\SyncApplicationService;
use App\Sync\Domain\Contract\SyncEntityState;
use App\Sync\Domain\Contract\SyncOperation;
use App\Sync\Domain\Engine\SyncEngine;
use App\Sync\Domain\Policy\IdempotencyPolicy;
use App\Sync\Domain\Policy\VersionTransitionPolicy;
use App\Sync\Domain\Registry\InMemoryIdempotencyRegistry;
use App\Sync\Domain\ValueObject\SyncDecisionType;
use App\Sync\Domain\ValueObject\SyncEntityType;
use App\Sync\Domain\ValueObject\SyncOperationType;
use App\Sync\Infrastructure\Persistence\Doctrine\Entity\SyncJournalEntry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class SyncApplicationServiceTest extends TestCase
{
    public function testAppliesOperationInsideTransaction(): void
    {
        $tenantId = Uuid::v7();
        $entityId = Uuid::v7();

        $operation = $this->operation(
            $tenantId,
            $entityId
        );

        $registry =
            new InMemoryIdempotencyRegistry();

        $engine = new SyncEngine(
            new IdempotencyPolicy($registry),
            new VersionTransitionPolicy()
        );

        $gateway = $this->createMock(
            SyncEntityGateway::class
        );

        $gateway
            ->expects(self::once())
            ->method('stateFor')
            ->with($operation)
            ->willReturn(
                new SyncEntityState(
                    $tenantId,
                    $entityId,
                    4,
                    true
                )
            );

        $gateway
            ->expects(self::once())
            ->method('apply')
            ->with($operation)
            ->willReturn(
                new SyncEntityState(
                    $tenantId,
                    $entityId,
                    5,
                    true
                )
            );

        $journalWriter = $this->createMock(
            SyncJournalWriter::class
        );

        $journalWriter
            ->expects(self::once())
            ->method('save')
            ->with(
                self::callback(
                    static function (
                        SyncJournalEntry $entry
                    ) use ($operation): bool {
                        return $entry
                            ->operationId()
                            ->equals(
                                $operation->operationId()
                            )
                            && 5 === $entry->serverVersion()
                            && 'APPLY' === $entry->decision()
                            && $operation->fingerprint()
                                === $entry->fingerprint();
                    }
                )
            );

        $transactionManager =
            new class implements SyncTransactionManager {
                public int $executions = 0;

                public function transactional(
                    callable $operation
                ): mixed {
                    ++$this->executions;

                    return $operation();
                }
            };

        $service = new SyncApplicationService(
            $engine,
            $gateway,
            $journalWriter,
            $transactionManager
        );

        $result = $service->process(
            $operation
        );

        self::assertSame(
            SyncDecisionType::APPLY,
            $result->decision()
        );

        self::assertSame(
            5,
            $result->serverVersion()
        );

        self::assertSame(
            1,
            $transactionManager->executions
        );

        self::assertSame(
            $operation->fingerprint(),
            $registry->fingerprintFor(
                $operation->operationId()
            )
        );
    }

    public function testRejectedOperationDoesNotMutateOrWriteJournal(): void
    {
        $tenantId = Uuid::v7();
        $entityId = Uuid::v7();

        $operation = $this->operation(
            $tenantId,
            $entityId,
            baseVersion: 3
        );

        $engine = new SyncEngine(
            new IdempotencyPolicy(
                new InMemoryIdempotencyRegistry()
            ),
            new VersionTransitionPolicy()
        );

        $gateway = $this->createMock(
            SyncEntityGateway::class
        );

        $gateway
            ->expects(self::once())
            ->method('stateFor')
            ->willReturn(
                new SyncEntityState(
                    $tenantId,
                    $entityId,
                    4,
                    true
                )
            );

        $gateway
            ->expects(self::never())
            ->method('apply');

        $journalWriter = $this->createMock(
            SyncJournalWriter::class
        );

        $journalWriter
            ->expects(self::never())
            ->method('save');

        $transactionManager =
            new class implements SyncTransactionManager {
                public function transactional(
                    callable $operation
                ): mixed {
                    return $operation();
                }
            };

        $service = new SyncApplicationService(
            $engine,
            $gateway,
            $journalWriter,
            $transactionManager
        );

        $result = $service->process(
            $operation
        );

        self::assertSame(
            SyncDecisionType::REJECT,
            $result->decision()
        );

        self::assertSame(
            4,
            $result->serverVersion()
        );
    }

    public function testSameOperationIsNotAppliedTwice(): void
    {
        $tenantId = Uuid::v7();
        $entityId = Uuid::v7();

        $operation = $this->operation(
            $tenantId,
            $entityId
        );

        $registry =
            new InMemoryIdempotencyRegistry();

        $registry->register(
            $operation->operationId(),
            $operation->fingerprint()
        );

        $engine = new SyncEngine(
            new IdempotencyPolicy($registry),
            new VersionTransitionPolicy()
        );

        $gateway = $this->createMock(
            SyncEntityGateway::class
        );

        $gateway
            ->expects(self::once())
            ->method('stateFor')
            ->willReturn(
                new SyncEntityState(
                    $tenantId,
                    $entityId,
                    5,
                    true
                )
            );

        $gateway
            ->expects(self::never())
            ->method('apply');

        $journalWriter = $this->createMock(
            SyncJournalWriter::class
        );

        $journalWriter
            ->expects(self::never())
            ->method('save');

        $transactionManager =
            new class implements SyncTransactionManager {
                public function transactional(
                    callable $operation
                ): mixed {
                    return $operation();
                }
            };

        $service = new SyncApplicationService(
            $engine,
            $gateway,
            $journalWriter,
            $transactionManager
        );

        $result = $service->process(
            $operation
        );

        self::assertSame(
            SyncDecisionType::ALREADY_PROCESSED,
            $result->decision()
        );

        self::assertNull(
            $result->reason()
        );
    }

    private function operation(
        Uuid $tenantId,
        Uuid $entityId,
        int $baseVersion = 4
    ): SyncOperation {
        return new SyncOperation(
            operationId: Uuid::v7(),
            tenantId: $tenantId,
            deviceId: Uuid::v7(),
            entityType: SyncEntityType::EVIDENCE,
            entityId: $entityId,
            operationType: SyncOperationType::UPDATE,
            baseVersion: $baseVersion,
            payload: [
                'title' => 'Título offline',
            ],
            occurredAt: new \DateTimeImmutable(
                '2026-08-12T00:00:00-05:00'
            )
        );
    }
}
