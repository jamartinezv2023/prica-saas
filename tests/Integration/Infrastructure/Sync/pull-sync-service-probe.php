<?php

declare(strict_types=1);

use App\Kernel;
use App\Sync\Application\Service\PullSyncService;
use App\Sync\Domain\Pull\PullSyncRequest;
use App\Sync\Domain\Pull\ServerCursor;
use App\Sync\Infrastructure\Persistence\Doctrine\Entity\SyncJournalEntry;
use App\Sync\Infrastructure\Persistence\Doctrine\Repository\DoctrineSyncChangeFeed;
use App\Sync\Infrastructure\Persistence\Doctrine\Repository\SyncJournalWriter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerInterface;
use Symfony\Component\Uid\Uuid;

require dirname(__DIR__, 4) . '/vendor/autoload.php';

function requireCondition(
    bool $condition,
    string $message
): void {
    if (!$condition) {
        throw new RuntimeException(
            $message
        );
    }
}

/**
 * @param array<string, mixed> $payload
 */
function pullJournalEntry(
    Uuid $tenantId,
    Uuid $deviceId,
    string $fingerprintSeed,
    array $payload,
    string $decision = 'APPLY',
    ?int $serverVersion = 2
): SyncJournalEntry {
    return new SyncJournalEntry(
        operationId: Uuid::v7(),
        tenantId: $tenantId,
        deviceId: $deviceId,
        entityType: 'EVIDENCE',
        entityId: Uuid::v7(),
        operationType: 'UPDATE',
        baseVersion: 1,
        fingerprint: hash(
            'sha256',
            $fingerprintSeed
        ),
        decision: $decision,
        payload: $payload,
        occurredAt: new DateTimeImmutable(
            '2026-08-14T06:00:00-05:00'
        ),
        rejectionReason: 'APPLY' === $decision
            ? null
            : 'CONFLICT',
        serverVersion: $serverVersion
    );
}

$kernel = null;

try {
    /*
     * =========================================================
     * KERNEL + SERVICIOS PRODUCTIVOS
     * =========================================================
     */

    $kernel = new Kernel(
        'test',
        false
    );

    \App\Tests\Support\Database\IsolatedDatabaseLease::selected();
    $kernel->boot();
    \App\Tests\Support\Database\EffectiveDatabaseGuard::assertKernel($kernel);

    $container = $kernel->getContainer();

    if ($container->has('test.service_container')) {
        $testContainer = $container->get(
            'test.service_container'
        );

        if ($testContainer instanceof ContainerInterface) {
            $container = $testContainer;
        }
    }

    $entityManager = null;

    foreach (
        [
            'doctrine.orm.entity_manager',
            'doctrine.orm.default_entity_manager',
        ] as $serviceId
    ) {
        if (!$container->has($serviceId)) {
            continue;
        }

        $candidate = $container->get(
            $serviceId
        );

        if ($candidate instanceof EntityManagerInterface) {
            $entityManager = $candidate;

            break;
        }
    }

    if (!$entityManager instanceof EntityManagerInterface) {
        throw new RuntimeException(
            'No fue posible obtener el EntityManager.'
        );
    }

    $changeFeed = new DoctrineSyncChangeFeed(
        $entityManager
    );

    $pullService = new PullSyncService(
        $changeFeed
    );

    /*
     * =========================================================
     * FIXTURE
     *
     * Secuencia global esperada:
     *
     *   1 -> tenant A / A1 / APPLY
     *   2 -> tenant A / A2 / APPLY
     *   3 -> tenant B / B1 / APPLY
     *   4 -> tenant A / A3 / APPLY
     *   5 -> tenant A / REJECTED
     *
     * =========================================================
     */

    $tenantA = Uuid::v7();
    $tenantB = Uuid::v7();

    $deviceA1 = Uuid::v7();
    $deviceA2 = Uuid::v7();
    $deviceB1 = Uuid::v7();

    $entryA1 = pullJournalEntry(
        $tenantA,
        $deviceA1,
        'n6-3c-a1',
        [
            'marker' => 'A1',
        ]
    );

    $entryA2 = pullJournalEntry(
        $tenantA,
        $deviceA2,
        'n6-3c-a2',
        [
            'marker' => 'A2',
        ]
    );

    $entryB1 = pullJournalEntry(
        $tenantB,
        $deviceB1,
        'n6-3c-b1',
        [
            'marker' => 'B1',
        ]
    );

    $entryA3 = pullJournalEntry(
        $tenantA,
        $deviceA1,
        'n6-3c-a3',
        [
            'marker' => 'A3',
        ]
    );

    $entryRejected = pullJournalEntry(
        $tenantA,
        $deviceA2,
        'n6-3c-rejected',
        [
            'marker' => 'REJECTED',
        ],
        'REJECT',
        null
    );

    $writer = new SyncJournalWriter(
        $entityManager
    );

    foreach (
        [
            $entryA1,
            $entryA2,
            $entryB1,
            $entryA3,
            $entryRejected,
        ] as $entry
    ) {
        $writer->save(
            $entry
        );
    }

    $sequenceA1 = $entryA1->serverSequence();
    $sequenceA2 = $entryA2->serverSequence();
    $sequenceB1 = $entryB1->serverSequence();
    $sequenceA3 = $entryA3->serverSequence();
    $sequenceRejected = $entryRejected->serverSequence();

    if (
        null === $sequenceA1
        || null === $sequenceA2
        || null === $sequenceB1
        || null === $sequenceA3
        || null === $sequenceRejected
    ) {
        throw new RuntimeException(
            'No fue posible establecer las posiciones servidor.'
        );
    }

    requireCondition(
        $sequenceA1 < $sequenceA2
            && $sequenceA2 < $sequenceB1
            && $sequenceB1 < $sequenceA3
            && $sequenceA3 < $sequenceRejected,
        'La secuencia global no es estrictamente creciente.'
    );

    $entityManager->flush();
    $entityManager->clear();

    /*
     * =========================================================
     * PÁGINA 1 — TENANT A
     *
     * Cursor inicial + limit 2:
     *
     *   A1
     *   A2
     *
     * nextCursor = A2
     * =========================================================
     */

    $page1 = $pullService->pull(
        new PullSyncRequest(
            $tenantA,
            ServerCursor::initial(
                $tenantA
            ),
            2
        )
    );

    requireCondition(
        2 === $page1->changeCount(),
        'La primera página debe contener dos cambios.'
    );

    requireCondition(
        'A1' === (
            $page1->changes()[0]->payload()['marker']
            ?? null
        ),
        'La primera página debe comenzar con A1.'
    );

    requireCondition(
        'A2' === (
            $page1->changes()[1]->payload()['marker']
            ?? null
        ),
        'La primera página debe terminar con A2.'
    );

    requireCondition(
        $sequenceA2 === $page1->nextCursor()->position(),
        'El cursor de página 1 debe avanzar hasta A2.'
    );

    /*
     * =========================================================
     * PÁGINA 2 — REANUDACIÓN
     *
     * Debe saltar la posición global de tenant B.
     *
     * Cursor A2:
     *
     *   seq 3 -> B1, no pertenece a A
     *   seq 4 -> A3, sí pertenece a A
     *
     * nextCursor = A3
     * =========================================================
     */

    $page2 = $pullService->pull(
        new PullSyncRequest(
            $tenantA,
            $page1->nextCursor(),
            2
        )
    );

    requireCondition(
        1 === $page2->changeCount(),
        'La segunda página debe contener únicamente A3.'
    );

    requireCondition(
        'A3' === (
            $page2->changes()[0]->payload()['marker']
            ?? null
        ),
        'La segunda página debe contener A3.'
    );

    requireCondition(
        $sequenceA3 === $page2->nextCursor()->position(),
        'El cursor debe saltar el hueco global hasta A3.'
    );

    /*
     * =========================================================
     * PÁGINA 3 — FEED AGOTADO
     *
     * REJECTED existe después de A3, pero no es publicable.
     * El cursor debe permanecer exactamente en A3.
     * =========================================================
     */

    $page3 = $pullService->pull(
        new PullSyncRequest(
            $tenantA,
            $page2->nextCursor(),
            2
        )
    );

    requireCondition(
        0 === $page3->changeCount(),
        'Después de A3 no deben existir cambios publicables.'
    );

    requireCondition(
        $sequenceA3 === $page3->nextCursor()->position(),
        'Un pull vacío debe conservar el cursor solicitado.'
    );

    requireCondition(
        $page3
            ->nextCursor()
            ->tenantId()
            ->equals($tenantA),
        'El cursor vacío debe conservar el tenant.'
    );

    /*
     * =========================================================
     * AISLAMIENTO TENANT B
     * =========================================================
     */

    $tenantBResult = $pullService->pull(
        new PullSyncRequest(
            $tenantB,
            ServerCursor::initial(
                $tenantB
            ),
            10
        )
    );

    requireCondition(
        1 === $tenantBResult->changeCount(),
        'Tenant B debe recibir exactamente un cambio.'
    );

    requireCondition(
        'B1' === (
            $tenantBResult->changes()[0]->payload()['marker']
            ?? null
        ),
        'Tenant B debe recibir únicamente B1.'
    );

    requireCondition(
        $sequenceB1
            === $tenantBResult->nextCursor()->position(),
        'El cursor de tenant B debe avanzar hasta B1.'
    );

    requireCondition(
        $tenantBResult
            ->nextCursor()
            ->tenantId()
            ->equals($tenantB),
        'El cursor de tenant B perdió su aislamiento.'
    );


    /*
     * =========================================================
     * N.6.4b — CURSOR EN POSICIÓN DE OTRO TENANT
     * =========================================================
     *
     * El cursor representa una posición global del servidor.
     * Por tanto, tenant A puede reanudar desde la posición B1
     * y debe recibir únicamente A3.
     */

    $foreignGapResult = $pullService->pull(
        new PullSyncRequest(
            $tenantA,
            new ServerCursor(
                $tenantA,
                $sequenceB1
            ),
            10
        )
    );

    requireCondition(
        1 === $foreignGapResult->changeCount(),
        'Desde la posición B1, tenant A debe recibir sólo A3.'
    );

    requireCondition(
        'A3' === (
            $foreignGapResult->changes()[0]->payload()['marker']
            ?? null
        ),
        'El cambio posterior al hueco inter-tenant debe ser A3.'
    );

    requireCondition(
        $sequenceA3
            === $foreignGapResult->nextCursor()->position(),
        'El cursor debe avanzar desde B1 hasta A3.'
    );

    /*
     * =========================================================
     * N.6.4c — CURSOR MÁS ALLÁ DE LA COLA GLOBAL
     * =========================================================
     */

    $beyondTailPosition = $sequenceRejected + 100;

    $beyondTailResult = $pullService->pull(
        new PullSyncRequest(
            $tenantA,
            new ServerCursor(
                $tenantA,
                $beyondTailPosition
            ),
            10
        )
    );

    requireCondition(
        0 === $beyondTailResult->changeCount(),
        'Un cursor posterior a la cola global debe producir vacío.'
    );

    requireCondition(
        $beyondTailPosition
            === $beyondTailResult->nextCursor()->position(),
        'Un pull vacío debe conservar el cursor posterior a la cola.'
    );

    /*
     * =========================================================
     * N.6.4d — EQUIVALENCIA DE PAGINACIÓN
     * =========================================================
     *
     * Una consulta amplia debe producir exactamente la misma
     * secuencia lógica que concatenar páginas sucesivas.
     */

    $wideResult = $pullService->pull(
        new PullSyncRequest(
            $tenantA,
            ServerCursor::initial(
                $tenantA
            ),
            500
        )
    );

    $wideChanges = $wideResult->changes();

    $pagedChanges = array_merge(
        $page1->changes(),
        $page2->changes(),
        $page3->changes()
    );

    requireCondition(
        count($wideChanges) === count($pagedChanges),
        'La consulta amplia y la paginada difieren en cantidad.'
    );

    foreach ($wideChanges as $index => $wideChange) {
        $pagedChange = $pagedChanges[$index] ?? null;

        requireCondition(
            null !== $pagedChange,
            'La secuencia paginada perdió un cambio.'
        );

        if (null === $pagedChange) {
            throw new RuntimeException(
                'La secuencia paginada perdió un cambio.'
            );
        }

        requireCondition(
            $wideChange->position()
                === $pagedChange->position(),
            'Las posiciones difieren entre consulta amplia y paginada.'
        );

        requireCondition(
            $wideChange
                ->operationId()
                ->equals(
                    $pagedChange->operationId()
                ),
            'Los operationId difieren entre consulta amplia y paginada.'
        );

        requireCondition(
            $wideChange->payload()
                === $pagedChange->payload(),
            'Los payloads difieren entre consulta amplia y paginada.'
        );
    }

    requireCondition(
        $wideResult->nextCursor()->position()
            === $page3->nextCursor()->position(),
        'El cursor final amplio y paginado debe ser idéntico.'
    );

    fwrite(
        STDOUT,
        "PULL_SYNC_SERVICE_OK\n"
    );
} finally {
    if ($kernel instanceof Kernel) {
        $kernel->shutdown();
    }
}
