<?php

declare(strict_types=1);

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicPeriod;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicYear;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\SubjectArea;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\Evidence;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Kernel;
use App\Sync\Application\Service\SyncApplicationService;
use App\Sync\Domain\Contract\SyncOperation;
use App\Sync\Domain\Engine\SyncEngine;
use App\Sync\Domain\Policy\IdempotencyPolicy;
use App\Sync\Domain\Policy\VersionTransitionPolicy;
use App\Sync\Domain\ValueObject\SyncEntityType;
use App\Sync\Domain\ValueObject\SyncOperationType;
use App\Sync\Infrastructure\Entity\EvidenceSyncAdapter;
use App\Sync\Infrastructure\Persistence\Doctrine\Registry\DoctrineIdempotencyRegistry;
use App\Sync\Infrastructure\Persistence\Doctrine\Transaction\DoctrineSyncTransactionManager;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Campus;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Institution;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use App\Tests\Support\Sync\FailingSyncJournalWriter;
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
     * KERNEL + ENTITY MANAGER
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
     * Conservamos la conexión DBAL.
     *
     * Después de un rollback provocado por wrapInTransaction(),
     * el EntityManager puede quedar cerrado. La comprobación final
     * se hará directamente contra MariaDB mediante esta conexión,
     * evitando cualquier dato residual del Unit of Work.
     */
    $connection = $entityManager->getConnection();

    /*
     * =========================================================
     * GRAFO MÍNIMO DE DOMINIO
     * =========================================================
     */

    $tenant = new Tenant(
        'rollback-' . Uuid::v7()->toRfc4122(),
        'Tenant Rollback N4'
    );

    $institution = new Institution(
        $tenant,
        'Institución Rollback N4'
    );

    $campus = new Campus(
        $tenant,
        $institution,
        'Sede Rollback'
    );

    $user = new User(
        $tenant,
        'rollback-' . Uuid::v7()->toRfc4122()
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
        'N4RB',
        'Rollback Offline First'
    );

    $evidence = new Evidence(
        $tenant,
        $user,
        $campus,
        $academicPeriod,
        $subjectArea,
        'Título original antes del rollback',
        'Descripción original',
        new DateTimeImmutable('2026-08-12')
    );

    requireCondition(
        1 === $evidence->version(),
        'La Evidence debe iniciar en versión 1.'
    );

    $entities = [
        $tenant,
        $institution,
        $campus,
        $user,
        $academicYear,
        $academicPeriod,
        $subjectArea,
        $evidence,
    ];

    foreach ($entities as $entity) {
        $entityManager->persist(
            $entity
        );
    }

    $entityManager->flush();

    $evidenceId = $evidence->id();
    $tenantId = $tenant->id();

    /*
     * Verificación física inicial.
     */
    $before = $connection->fetchAssociative(
        <<<'SQL'
            SELECT
                title,
                version
            FROM evidences
            WHERE id = :id
            SQL,
        [
            'id' => $evidenceId->toBinary(),
        ]
    );

    if (false === $before) {
        throw new RuntimeException(
            'La Evidence inicial no existe en MariaDB.'
        );
    }

    requireCondition(
        'Título original antes del rollback'
            === $before['title'],
        'El título inicial no coincide.'
    );

    requireCondition(
        1 === (int) $before['version'],
        'La versión física inicial debe ser 1.'
    );

    /*
     * =========================================================
     * OPERACIÓN OFFLINE
     * =========================================================
     */

    $operation = new SyncOperation(
        operationId: Uuid::v7(),
        tenantId: $tenantId,
        deviceId: Uuid::v7(),
        entityType: SyncEntityType::EVIDENCE,
        entityId: $evidenceId,
        operationType: SyncOperationType::UPDATE,
        baseVersion: 1,
        payload: [
            'title' => 'ESTE TÍTULO DEBE SER REVERTIDO',
        ],
        occurredAt: new DateTimeImmutable(
            '2026-08-12T00:30:00-05:00'
        )
    );

    /*
     * =========================================================
     * ORQUESTADOR REAL
     * =========================================================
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

    $gateway = new EvidenceSyncAdapter(
        $entityManager
    );

    $transactionManager =
        new DoctrineSyncTransactionManager(
            $entityManager
        );

    /*
     * Este writer lanza una excepción DESPUÉS de que
     * EvidenceSyncAdapter haya mutado la Evidence en memoria.
     */
    $journalWriter =
        new FailingSyncJournalWriter();

    $service = new SyncApplicationService(
        $engine,
        $gateway,
        $journalWriter,
        $transactionManager
    );

    /*
     * =========================================================
     * EJECUCIÓN + FALLO DELIBERADO
     * =========================================================
     */

    $rollbackTriggered = false;

    try {
        $service->process(
            $operation
        );
    } catch (RuntimeException $exception) {
        requireCondition(
            'Fallo deliberado del journal para probar rollback.'
                === $exception->getMessage(),
            'Se recibió una excepción diferente de la esperada.'
        );

        $rollbackTriggered = true;
    }

    requireCondition(
        $rollbackTriggered,
        'La operación no produjo el fallo deliberado.'
    );

    /*
     * =========================================================
     * VERIFICACIÓN FÍSICA POST-ROLLBACK
     * =========================================================
     *
     * No utilizamos EntityManager::find().
     * Consultamos MariaDB directamente.
     */

    $after = $connection->fetchAssociative(
        <<<'SQL'
            SELECT
                title,
                version
            FROM evidences
            WHERE id = :id
            SQL,
        [
            'id' => $evidenceId->toBinary(),
        ]
    );

    if (false === $after) {
        throw new RuntimeException(
            'La Evidence desapareció después del rollback.'
        );
    }

    requireCondition(
        'Título original antes del rollback'
            === $after['title'],
        'ROLLBACK FALLÓ: el título modificado llegó a MariaDB.'
    );

    requireCondition(
        1 === (int) $after['version'],
        'ROLLBACK FALLÓ: la versión de Evidence cambió en MariaDB.'
    );

    /*
     * El journal tampoco debe contener la operación.
     */
    $journalCount = (int) $connection->fetchOne(
        <<<'SQL'
            SELECT COUNT(*)
            FROM sync_journal
            WHERE operation_id = :operationId
            SQL,
        [
            'operationId' => $operation
                ->operationId()
                ->toBinary(),
        ]
    );

    requireCondition(
        0 === $journalCount,
        'ROLLBACK FALLÓ: quedó una entrada en sync_journal.'
    );

    echo "ATOMIC_SYNC_ROLLBACK_OK\n";
} finally {
    if ($kernel instanceof Kernel) {
        $kernel->shutdown();
    }
}
