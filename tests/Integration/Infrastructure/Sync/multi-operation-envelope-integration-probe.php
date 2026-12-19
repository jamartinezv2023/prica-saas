<?php

declare(strict_types=1);

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicPeriod;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicYear;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\SubjectArea;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\Evidence;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Kernel;
use App\Sync\Application\Service\SyncApplicationService;
use App\Sync\Application\Service\SyncEnvelopeProcessor;
use App\Sync\Domain\Contract\SyncEnvelope;
use App\Sync\Domain\Contract\SyncOperation;
use App\Sync\Domain\Engine\SyncEngine;
use App\Sync\Domain\Policy\IdempotencyPolicy;
use App\Sync\Domain\Policy\VersionTransitionPolicy;
use App\Sync\Domain\ValueObject\SyncEntityType;
use App\Sync\Domain\ValueObject\SyncOperationType;
use App\Sync\Domain\ValueObject\SyncStatus;
use App\Sync\Infrastructure\Entity\EvidenceSyncAdapter;
use App\Sync\Infrastructure\Persistence\Doctrine\Registry\DoctrineIdempotencyRegistry;
use App\Sync\Infrastructure\Persistence\Doctrine\Repository\SyncJournalWriter;
use App\Sync\Infrastructure\Persistence\Doctrine\Transaction\DoctrineSyncTransactionManager;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Campus;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Institution;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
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

$kernel = null;

try {
    /*
     * =========================================================
     * KERNEL + CONTENEDOR REAL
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

    /*
     * =========================================================
     * ENTITY MANAGER REAL
     * =========================================================
     */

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

    $connection = $entityManager->getConnection();

    /*
     * =========================================================
     * CADENA REAL N.5 -> N.4
     * =========================================================
     *
     * No recuperamos SyncEnvelopeProcessor directamente del
     * contenedor porque Symfony puede inlinear servicios privados.
     *
     * Construimos explícitamente la misma cadena productiva con
     * implementaciones reales sobre el EntityManager de la base
     * efímera.
     */

    $idempotencyRegistry =
        new DoctrineIdempotencyRegistry(
            $entityManager
        );

    $engine = new SyncEngine(
        new IdempotencyPolicy(
            $idempotencyRegistry
        ),
        new VersionTransitionPolicy()
    );

    $entityGateway = new EvidenceSyncAdapter(
        $entityManager
    );

    $journalWriter = new SyncJournalWriter(
        $entityManager
    );

    $transactionManager =
        new DoctrineSyncTransactionManager(
            $entityManager
        );

    $operationProcessor =
        new SyncApplicationService(
            $engine,
            $entityGateway,
            $journalWriter,
            $transactionManager
        );

    $processor = new SyncEnvelopeProcessor(
        $operationProcessor
    );

    /*
     * =========================================================
     * GRAFO MÍNIMO DE DOMINIO
     * =========================================================
     */

    $tenant = new Tenant(
        'n5-4-' . Uuid::v7()->toRfc4122(),
        'Tenant N5.4'
    );

    $institution = new Institution(
        $tenant,
        'Institución N5.4'
    );

    $campus = new Campus(
        $tenant,
        $institution,
        'Sede N5.4'
    );

    $user = new User(
        $tenant,
        'n5-4-' . Uuid::v7()->toRfc4122()
            . '@example.test',
        str_repeat('a', 60)
    );

    $academicYear = new AcademicYear(
        $tenant,
        2026
    );

    $academicPeriod = new AcademicPeriod(
        $tenant,
        $academicYear,
        1,
        'Primer periodo',
        new DateTimeImmutable('2026-01-20'),
        new DateTimeImmutable('2026-04-10')
    );

    $subjectArea = new SubjectArea(
        $tenant,
        'N54',
        'Multi Operation Envelope'
    );

    /*
     * Evidence A y C existen.
     * Evidence B será deliberadamente inexistente.
     */

    $evidenceA = new Evidence(
        $tenant,
        $user,
        $campus,
        $academicPeriod,
        $subjectArea,
        'Título A original',
        'Descripción A',
        new DateTimeImmutable('2026-08-12')
    );

    $evidenceC = new Evidence(
        $tenant,
        $user,
        $campus,
        $academicPeriod,
        $subjectArea,
        'Título C original',
        'Descripción C',
        new DateTimeImmutable('2026-08-12')
    );

    requireCondition(
        1 === $evidenceA->version(),
        'Evidence A debe iniciar en versión 1.'
    );

    requireCondition(
        1 === $evidenceC->version(),
        'Evidence C debe iniciar en versión 1.'
    );

    foreach (
        [
            $tenant,
            $institution,
            $campus,
            $user,
            $academicYear,
            $academicPeriod,
            $subjectArea,
            $evidenceA,
            $evidenceC,
        ] as $entity
    ) {
        $entityManager->persist(
            $entity
        );
    }

    $entityManager->flush();

    $tenantId = $tenant->id();
    $deviceId = Uuid::v7();

    $evidenceAId = $evidenceA->id();
    $evidenceBId = Uuid::v7();
    $evidenceCId = $evidenceC->id();

    /*
     * =========================================================
     * TRES OPERACIONES DEL MISMO ENVELOPE
     * =========================================================
     */

    $operationA = new SyncOperation(
        operationId: Uuid::v7(),
        tenantId: $tenantId,
        deviceId: $deviceId,
        entityType: SyncEntityType::EVIDENCE,
        entityId: $evidenceAId,
        operationType: SyncOperationType::UPDATE,
        baseVersion: 1,
        payload: [
            'title' => 'Título A sync',
        ],
        occurredAt: new DateTimeImmutable(
            '2026-08-12T20:00:00-05:00'
        )
    );

    $operationB = new SyncOperation(
        operationId: Uuid::v7(),
        tenantId: $tenantId,
        deviceId: $deviceId,
        entityType: SyncEntityType::EVIDENCE,
        entityId: $evidenceBId,
        operationType: SyncOperationType::UPDATE,
        baseVersion: 1,
        payload: [
            'title' => 'Título B sync',
        ],
        occurredAt: new DateTimeImmutable(
            '2026-08-12T20:00:01-05:00'
        )
    );

    $operationC = new SyncOperation(
        operationId: Uuid::v7(),
        tenantId: $tenantId,
        deviceId: $deviceId,
        entityType: SyncEntityType::EVIDENCE,
        entityId: $evidenceCId,
        operationType: SyncOperationType::UPDATE,
        baseVersion: 1,
        payload: [
            'title' => 'Título C sync',
        ],
        occurredAt: new DateTimeImmutable(
            '2026-08-12T20:00:02-05:00'
        )
    );

    $envelope = new SyncEnvelope(
        envelopeId: Uuid::v7(),
        tenantId: $tenantId,
        deviceId: $deviceId,
        operations: [
            $operationA,
            $operationB,
            $operationC,
        ],
        clientCursor: null,
        createdAt: new DateTimeImmutable(
            '2026-08-12T20:00:03-05:00'
        )
    );

    /*
     * =========================================================
     * EJECUCIÓN REAL N.5 → N.4 → MARIADB
     * =========================================================
     */

    $result = $processor->process(
        $envelope
    );

    /*
     * =========================================================
     * CONTRATO DEL RESULTADO
     * =========================================================
     */

    requireCondition(
        SyncStatus::ACCEPTED
            === $result->statusFor(
                $operationA->operationId()
            ),
        'La operación A debe quedar ACCEPTED.'
    );

    requireCondition(
        SyncStatus::REJECTED
            === $result->statusFor(
                $operationB->operationId()
            ),
        'La operación B debe quedar REJECTED.'
    );

    requireCondition(
        SyncStatus::ACCEPTED
            === $result->statusFor(
                $operationC->operationId()
            ),
        'La operación C debe quedar ACCEPTED.'
    );

    requireCondition(
        2 === $result->acceptedCount(),
        'El envelope debe contener exactamente 2 ACCEPTED.'
    );

    requireCondition(
        1 === $result->rejectedCount(),
        'El envelope debe contener exactamente 1 REJECTED.'
    );

    requireCondition(
        0 === $result->conflictCount(),
        'El envelope no debe contener conflictos.'
    );

    requireCondition(
        [] === $result->conflicts(),
        'La lista de conflictos debe estar vacía.'
    );

    /*
     * =========================================================
     * VERIFICACIÓN FÍSICA DIRECTA EN MARIADB
     * =========================================================
     */

    $rowA = $connection->fetchAssociative(
        <<<'SQL'
            SELECT title, version
            FROM evidences
            WHERE id = :id
            SQL,
        [
            'id' => $evidenceAId->toBinary(),
        ]
    );

    $rowB = $connection->fetchAssociative(
        <<<'SQL'
            SELECT title, version
            FROM evidences
            WHERE id = :id
            SQL,
        [
            'id' => $evidenceBId->toBinary(),
        ]
    );

    $rowC = $connection->fetchAssociative(
        <<<'SQL'
            SELECT title, version
            FROM evidences
            WHERE id = :id
            SQL,
        [
            'id' => $evidenceCId->toBinary(),
        ]
    );

    if (false === $rowA) {
        throw new RuntimeException(
            'Evidence A debe existir físicamente.'
        );
    }

    requireCondition(
        false === $rowB,
        'Evidence B debe continuar inexistente.'
    );

    if (false === $rowC) {
        throw new RuntimeException(
            'Evidence C debe existir físicamente.'
        );
    }

    requireCondition(
        'Título A sync' === $rowA['title'],
        'Evidence A no conservó el título sincronizado.'
    );

    requireCondition(
        2 === (int) $rowA['version'],
        'Evidence A debe quedar en versión 2.'
    );

    requireCondition(
        'Título C sync' === $rowC['title'],
        'Evidence C no conservó el título sincronizado.'
    );

    requireCondition(
        2 === (int) $rowC['version'],
        'Evidence C debe quedar en versión 2.'
    );

    /*
     * =========================================================
     * VERIFICACIÓN FÍSICA DEL JOURNAL
     * =========================================================
     *
     * Semántica N.4:
     *
     * APPLY  -> journal
     * REJECT -> no journal
     */

    $journalA = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM sync_journal
            WHERE operation_id = :operationId
            SQL,
        [
            'operationId' => $operationA
                ->operationId()
                ->toBinary(),
        ]
    );

    $journalB = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM sync_journal
            WHERE operation_id = :operationId
            SQL,
        [
            'operationId' => $operationB
                ->operationId()
                ->toBinary(),
        ]
    );

    $journalC = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM sync_journal
            WHERE operation_id = :operationId
            SQL,
        [
            'operationId' => $operationC
                ->operationId()
                ->toBinary(),
        ]
    );

    requireCondition(
        1 === $journalA,
        'La operación A debe existir una vez en sync_journal.'
    );

    requireCondition(
        0 === $journalB,
        'La operación B rechazada no debe existir en sync_journal.'
    );

    requireCondition(
        1 === $journalC,
        'La operación C debe existir una vez en sync_journal.'
    );

    /*
     * Verificación adicional: las entradas aceptadas deben
     * corresponder realmente a decisiones APPLY.
     */

    $decisionA = $connection->fetchOne(
        <<<'SQL'
            SELECT decision
            FROM sync_journal
            WHERE operation_id = :operationId
            SQL,
        [
            'operationId' => $operationA
                ->operationId()
                ->toBinary(),
        ]
    );

    $decisionC = $connection->fetchOne(
        <<<'SQL'
            SELECT decision
            FROM sync_journal
            WHERE operation_id = :operationId
            SQL,
        [
            'operationId' => $operationC
                ->operationId()
                ->toBinary(),
        ]
    );

    requireCondition(
        'APPLY' === $decisionA,
        'El journal de A debe registrar APPLY.'
    );

    requireCondition(
        'APPLY' === $decisionC,
        'El journal de C debe registrar APPLY.'
    );

    echo "MULTI_OPERATION_ENVELOPE_INTEGRATION_OK\n";
} finally {
    if ($kernel instanceof Kernel) {
        $kernel->shutdown();
    }
}
