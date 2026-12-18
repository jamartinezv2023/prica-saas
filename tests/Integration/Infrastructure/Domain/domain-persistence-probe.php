<?php

declare(strict_types=1);

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicPeriod;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicYear;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\SubjectArea;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\AuditEvent;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\Evidence;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\EvidenceFile;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\Person;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Kernel;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Campus;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Institution;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerInterface;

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

/**
 * @template T of object
 *
 * @param EntityManagerInterface $entityManager
 * @param class-string<T>         $class
 * @param mixed                   $id
 *
 * @return T
 */
function reloadEntity(
    EntityManagerInterface $entityManager,
    string $class,
    mixed $id
): object {
    $entity = $entityManager->find(
        $class,
        $id
    );

    if (!$entity instanceof $class) {
        throw new RuntimeException(
            sprintf(
                'No fue posible reconstruir %s.',
                $class
            )
        );
    }

    return $entity;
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
     * TENANT
     * =========================================================
     */

    $tenant = new Tenant(
        'ciclo-m-demo',
        'Institución Ciclo M',
        'PRO'
    );

    $institution = new Institution(
        $tenant,
        'Institución Educativa Ciclo M'
    );

    $institution->changeIdentification(
        '900123456-7',
        '176001000001'
    );

    $institution->changeContact(
        'contacto.ciclom@example.test',
        '6021234567'
    );

    $institution->changeLocation(
        'Carrera 1 # 2-03',
        'Palmira',
        'Valle del Cauca'
    );

    $campus = new Campus(
        $tenant,
        $institution,
        'Sede Principal'
    );

    $campus->changeDaneCode(
        '17600100000101'
    );

    $campus->changeAddress(
        'Carrera 1 # 2-03'
    );

    /*
     * =========================================================
     * IDENTITY
     * =========================================================
     */

    $person = new Person(
        $tenant,
        'Docente',
        'Integración'
    );

    $person->changeDocument(
        'CC',
        '1234567890'
    );

    $person->changeContact(
        'docente.ciclom@example.test',
        '3001234567'
    );

    $user = new User(
        $tenant,
        'usuario.ciclom@example.test',
        'hash-ciclo-m-no-vacio',
        $person
    );

    $user->activate();

    /*
     * =========================================================
     * ACADEMIC
     * =========================================================
     */

    $academicYear = new AcademicYear(
        $tenant,
        2026,
        new DateTimeImmutable('2026-01-20'),
        new DateTimeImmutable('2026-11-30')
    );

    $academicYear->activate();

    $academicPeriod = new AcademicPeriod(
        $tenant,
        $academicYear,
        1,
        'Primer período',
        new DateTimeImmutable('2026-01-20'),
        new DateTimeImmutable('2026-04-10')
    );

    $academicPeriod->activate();

    $subjectArea = new SubjectArea(
        $tenant,
        'FIS',
        'Física'
    );

    /*
     * =========================================================
     * EVIDENCE
     * =========================================================
     */

    $evidence = new Evidence(
        $tenant,
        $user,
        $campus,
        $academicPeriod,
        $subjectArea,
        'Experimento de movimiento parabólico',
        'Evidencia integral generada durante el Ciclo M.',
        new DateTimeImmutable('2026-03-15')
    );

    $evidence->makePrivate();

    $checksum = hash(
        'sha256',
        'prica-ciclo-m-documento'
    );

    $evidenceFile = new EvidenceFile(
        $tenant,
        $evidence,
        'DOCUMENTO',
        'ciclo-m/evidencias/movimiento-parabolico.pdf',
        'movimiento-parabolico.pdf',
        'pdf',
        'application/pdf',
        4096,
        $checksum
    );

    /*
     * AuditEvent utiliza UUID escalares por diseño.
     */
    $auditEvent = new AuditEvent(
        eventCode: 'EVIDENCE.CREATED',
        tenantId: $tenant->id(),
        userId: $user->id(),
        resourceType: 'Evidence',
        resourceId: $evidence->id()->toRfc4122(),
        ipAddress: '127.0.0.1',
        userAgent: 'PRICA-Cycle-M',
        details: [
            'title' => $evidence->title(),
            'area' => $subjectArea->code(),
            'source' => 'domain-persistence-test',
        ]
    );

    /*
     * =========================================================
     * PRIMERA COMPUERTA:
     * VALIDACIÓN MULTITENANT ANTES DE PERSISTIR
     * =========================================================
     */

    $otherTenant = new Tenant(
        'ciclo-m-otro',
        'Otro Tenant'
    );

    $otherInstitution = new Institution(
        $otherTenant,
        'Institución de otro tenant'
    );

    $otherCampus = new Campus(
        $otherTenant,
        $otherInstitution,
        'Sede Externa'
    );

    $multitenantGuard = false;

    try {
        new Evidence(
            $tenant,
            $user,
            $otherCampus,
            $academicPeriod,
            $subjectArea,
            'Evidencia inválida',
            null,
            new DateTimeImmutable('2026-03-16')
        );
    } catch (InvalidArgumentException) {
        $multitenantGuard = true;
    }

    requireCondition(
        $multitenantGuard,
        'Evidence permitió relacionar objetos de tenants distintos.'
    );

    /*
     * =========================================================
     * PERSISTENCIA DEL GRAFO
     * =========================================================
     */

    $entities = [
        $tenant,
        $institution,
        $campus,
        $person,
        $user,
        $academicYear,
        $academicPeriod,
        $subjectArea,
        $evidence,
        $evidenceFile,
        $auditEvent,
    ];

    foreach ($entities as $entity) {
        $entityManager->persist(
            $entity
        );
    }

    $entityManager->flush();

    /*
     * AuditEvent utiliza bigint autogenerado.
     */
    $auditEventId = $auditEvent->id();

    requireCondition(
        null !== $auditEventId,
        'AuditEvent no recibió identificador después del flush.'
    );

    /*
     * Guardar identificadores antes de clear().
     */
    $tenantId = $tenant->id();
    $institutionId = $institution->id();
    $campusId = $campus->id();
    $personId = $person->id();
    $userId = $user->id();
    $academicYearId = $academicYear->id();
    $academicPeriodId = $academicPeriod->id();
    $subjectAreaId = $subjectArea->id();
    $evidenceId = $evidence->id();
    $evidenceFileId = $evidenceFile->id();

    $entityManager->clear();

    /*
     * =========================================================
     * SEGUNDA COMPUERTA:
     * RECONSTRUIR TODO DESDE MARIA DB
     * =========================================================
     */

    $reloadedTenant = reloadEntity(
        $entityManager,
        Tenant::class,
        $tenantId
    );

    $reloadedInstitution = reloadEntity(
        $entityManager,
        Institution::class,
        $institutionId
    );

    $reloadedCampus = reloadEntity(
        $entityManager,
        Campus::class,
        $campusId
    );

    $reloadedPerson = reloadEntity(
        $entityManager,
        Person::class,
        $personId
    );

    $reloadedUser = reloadEntity(
        $entityManager,
        User::class,
        $userId
    );

    $reloadedAcademicYear = reloadEntity(
        $entityManager,
        AcademicYear::class,
        $academicYearId
    );

    $reloadedAcademicPeriod = reloadEntity(
        $entityManager,
        AcademicPeriod::class,
        $academicPeriodId
    );

    $reloadedSubjectArea = reloadEntity(
        $entityManager,
        SubjectArea::class,
        $subjectAreaId
    );

    $reloadedEvidence = reloadEntity(
        $entityManager,
        Evidence::class,
        $evidenceId
    );

    $reloadedEvidenceFile = reloadEntity(
        $entityManager,
        EvidenceFile::class,
        $evidenceFileId
    );

    $reloadedAuditEvent = reloadEntity(
        $entityManager,
        AuditEvent::class,
        $auditEventId
    );

    /*
     * =========================================================
     * VALIDACIÓN DEL GRAFO RECONSTRUIDO
     * =========================================================
     */

    requireCondition(
        'ciclo-m-demo' === $reloadedTenant->slug(),
        'Tenant no conservó su slug.'
    );

    requireCondition(
        $reloadedInstitution
            ->tenant()
            ->id()
            ->equals($tenantId),
        'Institution perdió la asociación con Tenant.'
    );

    requireCondition(
        $reloadedCampus
            ->tenant()
            ->id()
            ->equals($tenantId),
        'Campus perdió Tenant.'
    );

    requireCondition(
        $reloadedCampus
            ->institution()
            ->id()
            ->equals($institutionId),
        'Campus perdió Institution.'
    );

    requireCondition(
        $reloadedPerson
            ->tenant()
            ->id()
            ->equals($tenantId),
        'Person perdió Tenant.'
    );

    requireCondition(
        $reloadedUser
            ->tenant()
            ->id()
            ->equals($tenantId),
        'User perdió Tenant.'
    );

    requireCondition(
        $reloadedUser->person() instanceof Person,
        'User perdió Person.'
    );

    requireCondition(
        $reloadedUser
            ->person()
            ?->id()
            ->equals($personId) ?? false,
        'User fue reconstruido con Person incorrecta.'
    );

    requireCondition(
        $reloadedAcademicYear
            ->tenant()
            ->id()
            ->equals($tenantId),
        'AcademicYear perdió Tenant.'
    );

    requireCondition(
        $reloadedAcademicPeriod
            ->tenant()
            ->id()
            ->equals($tenantId),
        'AcademicPeriod perdió Tenant.'
    );

    requireCondition(
        $reloadedAcademicPeriod
            ->academicYear()
            ->id()
            ->equals($academicYearId),
        'AcademicPeriod perdió AcademicYear.'
    );

    requireCondition(
        $reloadedSubjectArea
            ->tenant()
            ->id()
            ->equals($tenantId),
        'SubjectArea perdió Tenant.'
    );

    requireCondition(
        $reloadedEvidence
            ->tenant()
            ->id()
            ->equals($tenantId),
        'Evidence perdió Tenant.'
    );

    requireCondition(
        $reloadedEvidence
            ->author()
            ->id()
            ->equals($userId),
        'Evidence perdió User.'
    );

    requireCondition(
        $reloadedEvidence
            ->campus()
            ->id()
            ->equals($campusId),
        'Evidence perdió Campus.'
    );

    requireCondition(
        $reloadedEvidence
            ->academicPeriod()
            ->id()
            ->equals($academicPeriodId),
        'Evidence perdió AcademicPeriod.'
    );

    requireCondition(
        $reloadedEvidence
            ->area()
            ->id()
            ->equals($subjectAreaId),
        'Evidence perdió SubjectArea.'
    );

    requireCondition(
        $reloadedEvidence->isPrivate(),
        'Evidence no conservó la visibilidad PRIVATE.'
    );

    requireCondition(
        $reloadedEvidenceFile
            ->tenant()
            ->id()
            ->equals($tenantId),
        'EvidenceFile perdió Tenant.'
    );

    requireCondition(
        $reloadedEvidenceFile
            ->evidence()
            ->id()
            ->equals($evidenceId),
        'EvidenceFile perdió Evidence.'
    );

    requireCondition(
        $checksum === $reloadedEvidenceFile->checksumSha256(),
        'EvidenceFile no conservó su checksum.'
    );

    requireCondition(
        $reloadedAuditEvent->tenantId()?->equals(
            $tenantId
        ) ?? false,
        'AuditEvent perdió tenantId.'
    );

    requireCondition(
        $reloadedAuditEvent->userId()?->equals(
            $userId
        ) ?? false,
        'AuditEvent perdió userId.'
    );

    requireCondition(
        $evidenceId->toRfc4122()
            === $reloadedAuditEvent->resourceId(),
        'AuditEvent perdió resourceId.'
    );

    requireCondition(
        'EVIDENCE.CREATED'
            === $reloadedAuditEvent->eventCode(),
        'AuditEvent perdió eventCode.'
    );

    /*
     * =========================================================
     * TERCERA COMPUERTA:
     * FOREIGN KEYS FÍSICAS
     *
     * Intentar borrar Tenant debe ser rechazado porque
     * existen dependencias RESTRICT.
     * =========================================================
     */

    $foreignKeyGuard = false;

    try {
        $entityManager->remove(
            $reloadedTenant
        );

        $entityManager->flush();
    } catch (ForeignKeyConstraintViolationException) {
        $foreignKeyGuard = true;
    }

    requireCondition(
        $foreignKeyGuard,
        'La base permitió eliminar un Tenant con dependencias.'
    );

    /*
     * =========================================================
     * RESULTADO MACHINE-READABLE
     * =========================================================
     */

    $result = [
        'graphReloaded' => true,
        'multitenantGuard' => $multitenantGuard,
        'foreignKeyGuard' => $foreignKeyGuard,
        'tenantId' => $tenantId->toRfc4122(),
        'institutionId' => $institutionId->toRfc4122(),
        'campusId' => $campusId->toRfc4122(),
        'personId' => $personId->toRfc4122(),
        'userId' => $userId->toRfc4122(),
        'academicYearId' => $academicYearId->toRfc4122(),
        'academicPeriodId' => $academicPeriodId->toRfc4122(),
        'subjectAreaId' => $subjectAreaId->toRfc4122(),
        'evidenceId' => $evidenceId->toRfc4122(),
        'evidenceFileId' => $evidenceFileId->toRfc4122(),
        'auditEventId' => $auditEventId,
        'evidenceTitle' => $reloadedEvidence->title(),
        'fileCategory' => $reloadedEvidenceFile->category(),
        'auditCode' => $reloadedAuditEvent->eventCode(),
    ];

    echo json_encode(
        $result,
        JSON_THROW_ON_ERROR
        | JSON_UNESCAPED_SLASHES
        | JSON_UNESCAPED_UNICODE
    ),
    PHP_EOL;

    exit(0);
} catch (Throwable $throwable) {
    fwrite(
        STDERR,
        sprintf(
            "%s: %s%s%s:%d%s",
            $throwable::class,
            $throwable->getMessage(),
            PHP_EOL,
            $throwable->getFile(),
            $throwable->getLine(),
            PHP_EOL
        )
    );

    exit(1);
} finally {
    if ($kernel instanceof Kernel) {
        $kernel->shutdown();
    }
}
