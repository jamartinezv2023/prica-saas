<?php

declare(strict_types=1);

use App\Kernel;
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
function journalEntry(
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
     * KERNEL + ENTITY MANAGER REAL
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

    /*
     * =========================================================
     * FIXTURE DEL CHANGE FEED
     * =========================================================
     *
     * La secuencia es global.
     *
     *   seq 1 -> tenant A / device A1 / APPLY
     *   seq 2 -> tenant A / device A2 / APPLY
     *   seq 3 -> tenant B / device B1 / APPLY
     *   seq 4 -> tenant A / device A1 / APPLY
     *   seq 5 -> tenant A / device A2 / no publicable
     *
     * El pull de tenant A debe tolerar el hueco global producido
     * por tenant B.
     */

    $tenantA = Uuid::v7();
    $tenantB = Uuid::v7();

    $deviceA1 = Uuid::v7();
    $deviceA2 = Uuid::v7();
    $deviceB1 = Uuid::v7();

    $entryA1 = journalEntry(
        $tenantA,
        $deviceA1,
        'n6-3b-a1',
        [
            'marker' => 'A1',
        ]
    );

    $entryA2 = journalEntry(
        $tenantA,
        $deviceA2,
        'n6-3b-a2',
        [
            'marker' => 'A2',
        ]
    );

    $entryB1 = journalEntry(
        $tenantB,
        $deviceB1,
        'n6-3b-b1',
        [
            'marker' => 'B1',
        ]
    );

    $entryA3 = journalEntry(
        $tenantA,
        $deviceA1,
        'n6-3b-a3',
        [
            'marker' => 'A3',
        ]
    );

    $entryRejected = journalEntry(
        $tenantA,
        $deviceA2,
        'n6-3b-rejected',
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

    /*
     * La asignación ocurre en el writer y debe respetar
     * estrictamente el orden de persistencia.
     */

    $sequenceA1 = $entryA1->serverSequence();
    $sequenceA2 = $entryA2->serverSequence();
    $sequenceB1 = $entryB1->serverSequence();
    $sequenceA3 = $entryA3->serverSequence();
    $sequenceRejected = $entryRejected->serverSequence();

    requireCondition(
        null !== $sequenceA1
            && null !== $sequenceA2
            && null !== $sequenceB1
            && null !== $sequenceA3
            && null !== $sequenceRejected,
        'Todas las entradas deben recibir server_sequence.'
    );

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
     * ADAPTER PRODUCTIVO REAL
     * =========================================================
     */

    $changeFeed = new DoctrineSyncChangeFeed(
        $entityManager
    );

    /*
     * =========================================================
     * CASO 1
     *
     * Tenant A después de su primera posición.
     *
     * Debe recibir:
     *   A2
     *   A3
     *
     * No debe recibir:
     *   B1       -> otro tenant
     *   REJECTED -> no publicable
     * =========================================================
     */

    $changesA = $changeFeed->changesAfter(
        new ServerCursor(
            $tenantA,
            $sequenceA1
        ),
        10
    );

    requireCondition(
        2 === count($changesA),
        'Tenant A debe recibir exactamente dos cambios.'
    );

    requireCondition(
        $sequenceA2 === $changesA[0]->position(),
        'El primer cambio de tenant A debe ser A2.'
    );

    requireCondition(
        $sequenceA3 === $changesA[1]->position(),
        'El segundo cambio de tenant A debe ser A3.'
    );

    requireCondition(
        $changesA[0]->tenantId()->equals(
            $tenantA
        )
            && $changesA[1]->tenantId()->equals(
                $tenantA
            ),
        'El feed filtró incorrectamente el tenant.'
    );

    requireCondition(
        'A2' === ($changesA[0]->payload()['marker'] ?? null),
        'El payload de A2 no coincide.'
    );

    requireCondition(
        'A3' === ($changesA[1]->payload()['marker'] ?? null),
        'El payload de A3 no coincide.'
    );

    /*
     * =========================================================
     * CASO 2 — LIMIT
     * =========================================================
     */

    $limitedA = $changeFeed->changesAfter(
        new ServerCursor(
            $tenantA,
            $sequenceA1
        ),
        1
    );

    requireCondition(
        1 === count($limitedA),
        'limit=1 debe producir exactamente un cambio.'
    );

    requireCondition(
        $sequenceA2 === $limitedA[0]->position(),
        'limit=1 debe conservar el orden por server_sequence.'
    );

    /*
     * =========================================================
     * CASO 3 — AISLAMIENTO DE TENANT B
     * =========================================================
     *
     * Cursor 0 es el origen lógico del feed.
     */

    $changesB = $changeFeed->changesAfter(
        new ServerCursor(
            $tenantB,
            0
        ),
        10
    );

    requireCondition(
        1 === count($changesB),
        'Tenant B debe recibir exactamente su propio cambio.'
    );

    requireCondition(
        $sequenceB1 === $changesB[0]->position(),
        'Tenant B recibió una posición incorrecta.'
    );

    requireCondition(
        $changesB[0]->tenantId()->equals(
            $tenantB
        ),
        'Tenant B recibió información de otro tenant.'
    );

    /*
     * =========================================================
     * CASO 4 — CURSOR EN LA ÚLTIMA POSICIÓN PUBLICABLE
     * =========================================================
     */

    $afterLastA = $changeFeed->changesAfter(
        new ServerCursor(
            $tenantA,
            $sequenceA3
        ),
        10
    );

    requireCondition(
        [] === $afterLastA,
        'Después del último APPLY no deben existir cambios.'
    );

    /*
     * =========================================================
     * CASO 5 — EL DEVICE NO ES FRONTERA DEL PULL
     * =========================================================
     *
     * A1 fue generado por device A1.
     * A2 fue generado por device A2.
     *
     * El cursor sólo contiene tenant + posición, por lo que
     * ambos dispositivos contribuyen al mismo feed del tenant.
     */

    requireCondition(
        'A2' === ($changesA[0]->payload()['marker'] ?? null)
            && 'A3' === ($changesA[1]->payload()['marker'] ?? null),
        'El change feed parece estar segmentado por device.'
    );

    fwrite(
        STDOUT,
        "DOCTRINE_SYNC_CHANGE_FEED_OK\n"
    );
} finally {
    if ($kernel instanceof Kernel) {
        $kernel->shutdown();
    }
}
