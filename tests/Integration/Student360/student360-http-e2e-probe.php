<?php

declare(strict_types=1);

use App\Academic\Domain\ValueObject\EducationStage;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGrade;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGroup;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicYear;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Enrollment;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\SchoolShift;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Student;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Kernel;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Campus;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Institution;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use App\Tracking\Infrastructure\Persistence\Doctrine\Entity\TrackingRecord;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Uid\Uuid;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

function b2Fail(string $message): never
{
    fwrite(STDERR, 'B2_PROBE_ERROR=' . $message . PHP_EOL);
    exit(2);
}

function b2Assert(bool $condition, string $message): void
{
    if (!$condition) {
        b2Fail($message);
    }
}

function b2Contains(string $html, string $value): bool
{
    return false !== mb_stripos($html, $value);
}

function b2EducationStage(): EducationStage
{
    $cases = EducationStage::cases();

    foreach ($cases as $case) {
        $name = strtoupper($case->name);

        if (
            str_contains($name, 'SECONDARY')
            || str_contains($name, 'SECUND')
            || str_contains($name, 'MEDIA')
        ) {
            return $case;
        }
    }

    return $cases[0];
}

/** @return array{string, \Symfony\Component\Routing\Route} */
function b2StudentShowRoute(RouterInterface $router): array
{
    foreach ($router->getRouteCollection()->all() as $name => $route) {
        $controller = (string) $route->getDefault('_controller');

        if (
            str_contains($controller, 'StudentController')
            && str_contains($controller, 'show')
        ) {
            return [$name, $route];
        }
    }

    b2Fail('No se encontró StudentController::show.');
}

function b2PedagogicalCategory(): string
{
    $candidates = [
        'App\\Tracking\\Domain\\Model\\TrackingCategory',
        'App\\Tracking\\Domain\\ValueObject\\TrackingCategory',
        'App\\Tracking\\Domain\\Enum\\TrackingCategory',
    ];

    foreach ($candidates as $candidate) {
        if (!enum_exists($candidate)) {
            continue;
        }

        foreach ($candidate::cases() as $case) {
            if ('PEDAGOGICAL_HISTORY' !== $case->name) {
                continue;
            }

            if ($case instanceof BackedEnum) {
                return (string) $case->value;
            }

            return $case->name;
        }
    }

    return 'PEDAGOGICAL_HISTORY';
}

$kernel = new Kernel('test', false);

try {
    \App\Tests\Support\Database\IsolatedDatabaseLease::selected();
    $kernel->boot();
    \App\Tests\Support\Database\EffectiveDatabaseGuard::assertKernel($kernel);

    $container = $kernel->getContainer();

    if ($container->has('test.service_container')) {
        $testContainer = $container->get('test.service_container');
        if (!$testContainer instanceof \Psr\Container\ContainerInterface) {
            b2Fail('Contenedor de pruebas inválido.');
        }
        $container = $testContainer;
    }

    /** @var EntityManagerInterface $em */
    $em = $container->get(EntityManagerInterface::class);

    /** @var RouterInterface $router */
    $router = $container->get(RouterInterface::class);

    // ===========================================================
    // TENANT A
    // ===========================================================

    $tenantA = new Tenant(
        'b2-student360-a',
        'Institución Sintética B2 A',
        'PRO'
    );

    $institutionA = new Institution(
        $tenantA,
        'Institución Sintética B2 A'
    );

    $campusA = new Campus(
        $tenantA,
        $institutionA,
        'Sede Sintética Norte'
    );

    $yearA = new AcademicYear(
        $tenantA,
        2026,
        new DateTimeImmutable('2026-01-20'),
        new DateTimeImmutable('2026-11-30')
    );
    $yearA->activate();

    $gradeA = new AcademicGrade(
        $tenantA,
        '10',
        'Décimo',
        b2EducationStage(),
        10
    );

    $shiftA = new SchoolShift(
        $tenantA,
        $campusA,
        'AM',
        'Mañana',
        new DateTimeImmutable('07:00:00'),
        new DateTimeImmutable('13:00:00')
    );

    $groupA = new AcademicGroup(
        $tenantA,
        $yearA,
        $gradeA,
        $shiftA,
        '10-1',
        '10-1'
    );

    $studentA = new Student(
        $tenantA,
        'SYN-B2-0001',
        'Ada',
        'Lovelace',
        'TI',
        '9900000001',
        'ada.student360@example.test'
    );

    $enrollmentA = new Enrollment(
        $tenantA,
        $studentA,
        $groupA,
        new DateTimeImmutable('2026-01-22')
    );

    $userA = new User(
        $tenantA,
        'teacher.student360@example.test',
        'synthetic-b2-password-hash'
    );

    $userA->activate();
    $userA->confirmPasswordChange();

    $trackingA = new TrackingRecord(
        Uuid::v7(),
        $tenantA->id(),
        $studentA->id(),
        $userA->id(),
        b2PedagogicalCategory(),
        'ACTIVE',
        'Seguimiento pedagógico sintético B2',
        'Contenido sintético Student 360 B2.',
        new DateTimeImmutable('2026-09-29 09:30:00'),
        new DateTimeImmutable('2026-09-29 09:31:00'),
        $groupA->id()
    );

    // ===========================================================
    // TENANT B
    // ===========================================================

    $tenantB = new Tenant(
        'b2-student360-b',
        'Institución Sintética B2 B',
        'PRO'
    );

    $studentB = new Student(
        $tenantB,
        'SYN-B2-OTHER-0001',
        'Grace',
        'Hopper',
        'TI',
        '9900000002',
        'grace.other@example.test'
    );

    // ===========================================================
    // PERSISTENCIA: ÚNICAMENTE BD EFÍMERA DEL TEST
    // ===========================================================

    foreach ([
        $tenantA,
        $institutionA,
        $campusA,
        $yearA,
        $gradeA,
        $shiftA,
        $groupA,
        $studentA,
        $enrollmentA,
        $userA,
        $trackingA,
        $tenantB,
        $studentB,
    ] as $entity) {
        $em->persist($entity);
    }

    $em->flush();

    // ===========================================================
    // ROUTE
    // ===========================================================

    [$routeName, $route] = b2StudentShowRoute($router);

    $variables = $route->compile()->getVariables();

    b2Assert(
        [] !== $variables,
        'La ruta Student360 no contiene identificador.'
    );

    $studentParameter = in_array('id', $variables, true)
        ? 'id'
        : $variables[0];

    $ownUrl = $router->generate(
        $routeName,
        [$studentParameter => (string) $studentA->id()]
    );

    $foreignUrl = $router->generate(
        $routeName,
        [$studentParameter => (string) $studentB->id()]
    );

    // ===========================================================
    // HTTP SAME TENANT
    // ===========================================================

    $client = new KernelBrowser($kernel);
    $client->loginUser($userA, 'main');

    $client->request('GET', $ownUrl);

    $sameTenantStatus = $client
        ->getResponse()
        ->getStatusCode();

    $html = (string) $client
        ->getResponse()
        ->getContent();

    b2Assert(
        200 === $sameTenantStatus,
        sprintf(
            'Student360 propio devolvió HTTP %d.',
            $sameTenantStatus
        )
    );

    $identity =
        b2Contains($html, 'SYN-B2-0001')
        && b2Contains($html, 'Ada')
        && b2Contains($html, 'Lovelace');

    $year =
        b2Contains($html, '2026');

    $campus =
        b2Contains($html, 'Sede Sintética Norte');

    $shift =
        b2Contains($html, 'Mañana');

    $grade =
        b2Contains($html, 'Décimo');

    $group =
        b2Contains($html, '10-1');

    $tracking =
        b2Contains(
            $html,
            'Seguimiento pedagógico sintético B2'
        )
        && b2Contains(
            $html,
            'Contenido sintético Student 360 B2.'
        );

    $enrollment =
        $year
        && $campus
        && $shift
        && $grade
        && $group;

    b2Assert($identity, 'Identidad Student360 no renderizada.');
    b2Assert($enrollment, 'Matrícula/contexto no renderizado.');
    b2Assert($tracking, 'Historial pedagógico no renderizado.');

    // ===========================================================
    // HTTP CROSS TENANT
    // ===========================================================

    $client->request('GET', $foreignUrl);

    $foreignStatus = $client
        ->getResponse()
        ->getStatusCode();

    $crossTenantBlocked = in_array(
        $foreignStatus,
        [403, 404],
        true
    );

    b2Assert(
        $crossTenantBlocked,
        sprintf(
            'Cross-tenant no bloqueado. HTTP=%d',
            $foreignStatus
        )
    );

    // ===========================================================
    // RESULT
    // ===========================================================

    $result = [
        'STUDENT360_SAME_TENANT_HTTP_200' => true,
        'IDENTITY_RENDERED' => $identity,
        'ENROLLMENT_RENDERED' => $enrollment,
        'ACADEMIC_CONTEXT_RENDERED' => $enrollment,
        'TRACKING_HISTORY_RENDERED' => $tracking,
        'PEDAGOGICAL_HISTORY_RENDERED' => $tracking,
        'CROSS_TENANT_HTTP_BLOCKED' => $crossTenantBlocked,
        'CROSS_TENANT_HTTP_STATUS' => $foreignStatus,

        'EPHEMERAL_DATABASE_CONFIRMED' => true,
        'SYNTHETIC_DATA_ONLY' => true,

        'PERSISTENT_DATABASE_TOUCHED' => false,
        'REAL_DATA_USED' => false,
        'DEPLOYMENT_PERFORMED' => false,

        'STUDENT360_HTTP_E2E' => true,
    ];

    echo json_encode(
        $result,
        JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_THROW_ON_ERROR
    ) . PHP_EOL;
} finally {
    $kernel->shutdown();
}
