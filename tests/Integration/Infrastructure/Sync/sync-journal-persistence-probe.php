<?php

declare(strict_types=1);

use App\Kernel;
use App\Sync\Infrastructure\Persistence\Doctrine\Entity\SyncJournalEntry;
use App\Sync\Infrastructure\Persistence\Doctrine\Registry\DoctrineIdempotencyRegistry;
use App\Sync\Infrastructure\Persistence\Doctrine\Repository\DoctrineSyncJournalRepository;
use App\Sync\Infrastructure\Persistence\Doctrine\Repository\SyncJournalWriter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerInterface;
use Symfony\Component\Uid\Uuid;

require dirname(__DIR__, 4) . '/vendor/autoload.php';

/**
 * @param bool   $condition
 * @param string $message
 */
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

$kernel = null;

try {
    $kernel = new Kernel(
        'test',
        false
    );

    \App\Tests\Support\Database\IsolatedDatabaseLease::selected();
    $kernel->boot();
    \App\Tests\Support\Database\EffectiveDatabaseGuard::assertKernel($kernel);

    $container = $kernel->getContainer();

    /*
     * En entorno TEST Symfony puede haber inlined servicios privados.
     * Utilizamos el test.service_container, exactamente como lo hace
     * DomainPersistenceFlowTest.
     */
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
            'No fue posible obtener el EntityManager de Doctrine.'
        );
    }

    /*
     * =========================================================
     * OPERACIÓN OFFLINE
     * =========================================================
     */

    $operationId = Uuid::v7();
    $tenantId = Uuid::v7();
    $deviceId = Uuid::v7();
    $entityId = Uuid::v7();

    $fingerprint = hash(
        'sha256',
        'prica-offline-operation'
    );

    $payload = [
        'title' => 'Evidencia sincronizada',
        'version' => 5,
        'offline' => true,
    ];

    $entry = new SyncJournalEntry(
        operationId: $operationId,
        tenantId: $tenantId,
        deviceId: $deviceId,
        entityType: 'Evidence',
        entityId: $entityId,
        operationType: 'UPDATE',
        baseVersion: 4,
        fingerprint: $fingerprint,
        decision: 'APPLY',
        payload: $payload,
        occurredAt: new DateTimeImmutable(
            '2026-08-08T20:00:00-05:00'
        ),
        serverVersion: 4
    );

    /*
     * =========================================================
     * PERSISTENCIA
     * =========================================================
     */

    $writer = new SyncJournalWriter(
        $entityManager
    );

    $writer->save(
        $entry
    );

    $serverSequenceA = $entry->serverSequence();

    requireCondition(
        null !== $serverSequenceA
            && $serverSequenceA > 0,
        'La primera entrada no recibió una secuencia servidor positiva.'
    );

    /*
     * Segunda operación independiente.
     *
     * Debe recibir una posición estrictamente posterior a la primera.
     */
    $operationIdB = Uuid::v7();
    $entityIdB = Uuid::v7();

    $fingerprintB = hash(
        'sha256',
        'prica-offline-operation-b'
    );

    $payloadB = [
        'title' => 'Segunda evidencia sincronizada',
        'version' => 8,
        'offline' => true,
    ];

    $entryB = new SyncJournalEntry(
        operationId: $operationIdB,
        tenantId: $tenantId,
        deviceId: $deviceId,
        entityType: 'Evidence',
        entityId: $entityIdB,
        operationType: 'UPDATE',
        baseVersion: 7,
        fingerprint: $fingerprintB,
        decision: 'APPLY',
        payload: $payloadB,
        occurredAt: new DateTimeImmutable(
            '2026-08-08T20:01:00-05:00'
        ),
        serverVersion: 7
    );

    $writer->save(
        $entryB
    );

    $serverSequenceB = $entryB->serverSequence();

    requireCondition(
        null !== $serverSequenceB
            && $serverSequenceB > $serverSequenceA,
        'La segunda entrada no recibió una secuencia '
        . 'estrictamente posterior a la primera.'
    );

    $entityManager->flush();

    /*
     * Clear() obliga a que las siguientes lecturas salgan
     * realmente de MariaDB y no del Unit of Work.
     */
    $entityManager->clear();

    /*
     * =========================================================
     * RECUPERACIÓN MEDIANTE REPOSITORY
     * =========================================================
     */

    $repository = new DoctrineSyncJournalRepository(
        $entityManager
    );

    requireCondition(
        $repository->contains($operationId),
        'La operación persistida no fue encontrada.'
    );

    $persistedFingerprint =
        $repository->fingerprintFor(
            $operationId
        );

    requireCondition(
        $persistedFingerprint === $fingerprint,
        'El fingerprint recuperado no coincide.'
    );

    /*
     * =========================================================
     * RECUPERACIÓN DE LA ENTIDAD COMPLETA
     * =========================================================
     */

    $reloaded = $entityManager->find(
        SyncJournalEntry::class,
        $operationId
    );

    if (!$reloaded instanceof SyncJournalEntry) {
        throw new RuntimeException(
            'SyncJournalEntry no pudo recargarse.'
        );
    }

    requireCondition(
        $reloaded->operationId()->equals(
            $operationId
        ),
        'operationId no sobrevivió a la persistencia.'
    );

    requireCondition(
        $reloaded->tenantId()->equals(
            $tenantId
        ),
        'tenantId no sobrevivió a la persistencia.'
    );

    requireCondition(
        $reloaded->deviceId()->equals(
            $deviceId
        ),
        'deviceId no sobrevivió a la persistencia.'
    );

    requireCondition(
        $reloaded->entityId()->equals(
            $entityId
        ),
        'entityId no sobrevivió a la persistencia.'
    );

    requireCondition(
        $reloaded->payload() === $payload,
        'El payload persistido no conserva su contenido.'
    );

    requireCondition(
        $reloaded->fingerprint() === $fingerprint,
        'La entidad recargada no conserva el fingerprint.'
    );

    requireCondition(
        'APPLY' === $reloaded->decision(),
        'La decisión persistida no coincide.'
    );

    requireCondition(
        4 === $reloaded->baseVersion(),
        'La versión base persistida no coincide.'
    );

    requireCondition(
        4 === $reloaded->serverVersion(),
        'La versión de servidor persistida no coincide.'
    );


    requireCondition(
        $serverSequenceA === $reloaded->serverSequence(),
        'La secuencia servidor de la primera entrada '
        . 'no sobrevivió a la persistencia.'
    );

    $reloadedB = $entityManager->find(
        SyncJournalEntry::class,
        $operationIdB
    );

    if (!$reloadedB instanceof SyncJournalEntry) {
        throw new RuntimeException(
            'La segunda SyncJournalEntry no pudo recargarse.'
        );
    }

    requireCondition(
        $serverSequenceB === $reloadedB->serverSequence(),
        'La secuencia servidor de la segunda entrada '
        . 'no sobrevivió a la persistencia.'
    );

    requireCondition(
        null !== $reloaded->serverSequence()
            && null !== $reloadedB->serverSequence()
            && $reloadedB->serverSequence()
                > $reloaded->serverSequence(),
        'El orden monotónico no sobrevivió al round-trip '
        . 'contra MariaDB.'
    );

    /*
     * Verificación física independiente del Unit of Work.
     */
    $physicalSequences = $entityManager
        ->getConnection()
        ->fetchFirstColumn(
            <<<'SQL'
                SELECT server_sequence
                FROM sync_journal
                WHERE operation_id IN (:operation_a, :operation_b)
                ORDER BY server_sequence ASC
                SQL,
            [
                'operation_a' => $operationId->toBinary(),
                'operation_b' => $operationIdB->toBinary(),
            ]
        );

    requireCondition(
        2 === count($physicalSequences),
        'MariaDB no contiene físicamente las dos entradas esperadas.'
    );

    requireCondition(
        (int) $physicalSequences[0] === $serverSequenceA,
        'La posición física de la primera entrada no coincide.'
    );

    requireCondition(
        (int) $physicalSequences[1] === $serverSequenceB,
        'La posición física de la segunda entrada no coincide.'
    );

    /*
     * =========================================================
     * IDEMPOTENCIA PERSISTENTE
     * =========================================================
     */

    $idempotencyRegistry =
        new DoctrineIdempotencyRegistry(
            $entityManager
        );

    requireCondition(
        $idempotencyRegistry->fingerprintFor(
            $operationId
        ) === $fingerprint,
        'El registro idempotente no recuperó '
        . 'el fingerprint esperado.'
    );

    /*
     * Registrar la misma operationId con el mismo fingerprint
     * debe ser una operación idempotente.
     */
    $idempotencyRegistry->register(
        $operationId,
        $fingerprint
    );

    /*
     * Registrar la misma operationId con un fingerprint distinto
     * debe producir una colisión.
     */
    $collisionDetected = false;

    try {
        $idempotencyRegistry->register(
            $operationId,
            hash(
                'sha256',
                'different-operation'
            )
        );
    } catch (LogicException) {
        $collisionDetected = true;
    }

    requireCondition(
        $collisionDetected,
        'No se detectó la colisión de idempotencia.'
    );

    /*
     * Una operación inexistente debe permanecer desconocida.
     */
    $unknownOperationId = Uuid::v7();

    requireCondition(
        !$repository->contains(
            $unknownOperationId
        ),
        'El repository reportó una operación inexistente.'
    );

    requireCondition(
        null === $repository->fingerprintFor(
            $unknownOperationId
        ),
        'Una operación inexistente devolvió fingerprint.'
    );

    echo "SYNC_JOURNAL_PERSISTENCE_OK\n";
} finally {
    if ($kernel instanceof Kernel) {
        $kernel->shutdown();
    }
}
