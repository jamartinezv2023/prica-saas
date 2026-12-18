<?php

declare(strict_types=1);

use App\Academic\Domain\ValueObject\EducationStage;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\{AcademicGrade, AcademicGroup, AcademicPeriod, AcademicYear, Enrollment, SchoolShift, Student, Subject, SubjectArea, TeachingAssignment};
use App\Gid\Infrastructure\Persistence\Doctrine\Entity\{GidAreaRevision, GidLessonPlan, GidLessonPlanRevision};
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\{Role, User, UserRole};
use App\Kernel;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Campus, Institution, Tenant};
use App\Tests\Support\Database\{EffectiveDatabaseGuard, IsolatedDatabaseLease};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Uid\Uuid;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

function b602Require(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function b602Manager(Kernel $kernel): EntityManagerInterface
{
    $kernel->boot();
    EffectiveDatabaseGuard::assertKernel($kernel);
    $container = $kernel->getContainer()->get('test.service_container');
    if (!$container instanceof Psr\Container\ContainerInterface) {
        throw new RuntimeException('TEST_CONTAINER_MISSING');
    }
    $em = $container->get(EntityManagerInterface::class);
    if (!$em instanceof EntityManagerInterface) {
        throw new RuntimeException('ENTITY_MANAGER_MISSING');
    }
    return $em;
}

function b602Status(KernelBrowser $browser, int $expected, string $gate): void
{
    $actual = $browser->getResponse()->getStatusCode();
    b602Require($actual === $expected, $gate . '|HTTP=' . $actual);
}

function b602Html(KernelBrowser $browser): string
{
    return (string) $browser->getResponse()->getContent();
}

function b602Token(KernelBrowser $browser, string $selector): string
{
    $node = $browser->getCrawler()->filter($selector);
    b602Require($node->count() > 0, 'CSRF_FORM_MISSING');
    $token = (string) $node->first()->attr('value');
    b602Require($token !== '', 'CSRF_TOKEN_MISSING');
    return $token;
}

function b602Login(string $email, string $password): KernelBrowser
{
    $browser = new KernelBrowser(new Kernel('test', false));
    $browser->request('GET', '/login');
    b602Status($browser, 200, 'LOGIN_FORM');
    $browser->request('POST', '/login', [
        '_username' => $email,
        '_password' => $password,
        '_csrf_token' => b602Token($browser, 'input[name="_csrf_token"]'),
    ]);
    b602Status($browser, 302, 'LOGIN_SUBMIT');
    b602Require(!str_contains((string) $browser->getResponse()->headers->get('Location'), '/login'), 'LOGIN_REJECTED');
    $browser->request('GET', '/dashboard');
    b602Status($browser, 200, 'AUTHENTICATED_DASHBOARD');
    return $browser;
}

/** @return array{Tenant, AcademicGroup, Subject, User, Student} */
function b602Fixture(EntityManagerInterface $em, string $suffix, string $password): array
{
    $tenant = new Tenant('b602-synthetic-' . $suffix, 'B6 Tenant ' . $suffix, 'PRO');
    $tenant->activate();
    $institution = new Institution($tenant, 'B6 Institution ' . $suffix);
    $campus = new Campus($tenant, $institution, 'B6 Campus ' . $suffix);
    $today = new DateTimeImmutable('today');
    $year = new AcademicYear(
        $tenant,
        (int) $today->format('Y'),
        $today->setDate((int) $today->format('Y'), 1, 1),
        $today->setDate((int) $today->format('Y'), 12, 31)
    );
    $year->activate();
    $grade = new AcademicGrade($tenant, '10', 'Decimo B6', EducationStage::MEDIA, 10);
    $shift = new SchoolShift($tenant, $campus, 'AM', 'B6 Jornada ' . $suffix);
    $group = new AcademicGroup($tenant, $year, $grade, $shift, 'B6-' . $suffix, 'B6 Group ' . $suffix);
    $area = new SubjectArea($tenant, 'SCI', 'B6 Ciencias');
    $subject = new Subject($tenant, $area, 'PHY', 'B6 Fisica ' . $suffix);
    $user = new User($tenant, 'b602-' . $suffix . '@example.test', password_hash($password, PASSWORD_BCRYPT));
    $user->activate();
    $user->confirmPasswordChange();
    $student = new Student($tenant, 'B6-' . $suffix, 'Student' . $suffix, 'Synthetic', 'TI', $suffix === 'A' ? '9910000001' : '9910000002', 'student-' . $suffix . '@example.test');
    $enrollment = new Enrollment($tenant, $student, $group, $today);
    foreach ([$tenant, $institution, $campus, $year, $grade, $shift, $group, $area, $subject, $user, $student, $enrollment] as $entity) {
        $em->persist($entity);
    }
    return [$tenant, $group, $subject, $user, $student];
}

/** @return array<string, string> */
function areaContent(string $title): array
{
    return [
        'title' => $title, 'competencies' => 'Explicar la conservación de energía',
        'outcomes' => 'Modelar un fenómeno físico', 'criteria' => 'Usar evidencias experimentales',
        'methodology' => 'Experimento de energía y análisis de datos',
        'dua' => 'Representaciones múltiples y apoyos accesibles', 'resources' => 'Simulación y guía de trabajo',
    ];
}

$kernel = new Kernel('test', false);
try {
    IsolatedDatabaseLease::selected();
    $em = b602Manager($kernel);
    $password = bin2hex(random_bytes(24));
    [$tenantA, $groupA, $subjectA, $teacher, ] = b602Fixture($em, 'A', $password);
    [$tenantB, $groupB, $subjectB, $foreignTeacher, ] = b602Fixture($em, 'B', $password);
    $other = new User($tenantA, 'b602-other@example.test', password_hash($password, PASSWORD_BCRYPT));
    $other->activate();
    $other->confirmPasswordChange();
    $noRole = new User($tenantA, 'b602-no-role@example.test', password_hash($password, PASSWORD_BCRYPT));
    $noRole->activate();
    $noRole->confirmPasswordChange();
    $roleA = Role::tenant($tenantA->id(), 'ROLE_TEACHER', 'B602 Teacher A');
    $roleB = Role::tenant($tenantB->id(), 'ROLE_TEACHER', 'B602 Teacher B');
    $otherGroup = new AcademicGroup($tenantA, $groupA->academicYear(), $groupA->academicGrade(), $groupA->schoolShift(), 'B602-NEXT', 'B602 Parallel group');
    $otherSubject = new Subject($tenantA, $subjectA->subjectArea(), 'CHEM', 'B602 Chemistry');
    $assignment = new TeachingAssignment($tenantA, $teacher, $subjectA, $groupA);
    $sameContext = new TeachingAssignment($tenantA, $teacher, $subjectA, $otherGroup);
    $incompatible = new TeachingAssignment($tenantA, $teacher, $otherSubject, $groupA);
    $otherAssignment = new TeachingAssignment($tenantA, $other, $subjectA, $groupA);
    $noRoleAssignment = new TeachingAssignment($tenantA, $noRole, $subjectA, $groupA);
    $foreignAssignment = new TeachingAssignment($tenantB, $foreignTeacher, $subjectB, $groupB);
    $today = new DateTimeImmutable('today');
    $period = new AcademicPeriod($tenantA, $groupA->academicYear(), 1, 'B602 Active period', $today->modify('-3 days'), $today->modify('+3 days'));
    $period->activate();
    $closedPeriod = new AcademicPeriod($tenantA, $groupA->academicYear(), 2, 'B602 Closed period', $today->modify('-10 days'), $today->modify('-4 days'));
    $closedPeriod->close();
    $differentYear = new AcademicYear($tenantA, (int) $today->format('Y') + 1);
    $differentYearPeriod = new AcademicPeriod($tenantA, $differentYear, 1, 'B602 Different year', $today, $today->modify('+7 days'));
    $differentYearPeriod->activate();
    $foreignPeriod = new AcademicPeriod($tenantB, $groupB->academicYear(), 1, 'B602 Foreign period', $today->modify('-3 days'), $today->modify('+3 days'));
    $foreignPeriod->activate();
    $otherRevision = new GidAreaRevision($otherAssignment, $period, $other, areaContent('B602 PRIVATE OTHER'));
    $foreignRevision = new GidAreaRevision($foreignAssignment, $foreignPeriod, $foreignTeacher, areaContent('B602 PRIVATE FOREIGN'));
    foreach ([$other, $noRole, $roleA, $roleB, new UserRole($tenantA, $teacher, $roleA), new UserRole($tenantA, $other, $roleA),
        new UserRole($tenantB, $foreignTeacher, $roleB), $otherGroup, $otherSubject, $assignment, $sameContext, $incompatible,
        $otherAssignment, $noRoleAssignment, $foreignAssignment, $period, $closedPeriod, $differentYear, $differentYearPeriod,
        $foreignPeriod, $otherRevision, $foreignRevision] as $entity) {
        $em->persist($entity);
    }
    $em->flush();
    $assignmentId = $assignment->id()->toRfc4122();
    $periodId = $period->id()->toRfc4122();
    $teacherId = $teacher->id();
    $kernel->shutdown();
    $gates = [];

    $anonymous = new KernelBrowser(new Kernel('test', false));
    $anonymous->request('GET', '/gid/area');
    b602Status($anonymous, 302, 'ANONYMOUS_AREA');
    b602Require(str_contains((string) $anonymous->getResponse()->headers->get('Location'), '/login'), 'ANONYMOUS_LOGIN_REDIRECT');
    $unprivileged = b602Login($noRole->email(), $password);
    $unprivileged->request('GET', '/gid/area');
    b602Status($unprivileged, 403, 'NO_TEACHER_ROLE');
    $gates['ROLE_GUARD'] = true;

    $browser = b602Login($teacher->email(), $password);
    $browser->request('GET', '/gid/area');
    b602Status($browser, 200, 'AREA_FORM');
    $html = b602Html($browser);
    b602Require(str_contains($html, 'B6 Fisica A') || str_contains($html, 'B602 Fisica A'), 'OWN_SUBJECT_MISSING');
    b602Require(str_contains($html, 'B602 Active period') && !str_contains($html, 'B602 Closed period')
        && !str_contains($html, 'B602 Foreign period') && !str_contains($html, 'B602 Different year'), 'PERIOD_CONTEXT_NOT_FILTERED');
    b602Require(!str_contains($html, 'B602 PRIVATE OTHER') && !str_contains($html, 'B602 PRIVATE FOREIGN'), 'FOREIGN_REVISION_DISCLOSED');
    $gates['CONTEXT_FILTERED'] = true;
    $token = b602Token($browser, 'form#area-new input[name="_token"]');
    $base = ['_token' => $token, 'action' => 'save', 'assignment' => $assignmentId, 'period' => $periodId] + areaContent('B602 Energy first');
    $browser->request('POST', '/gid/area', array_replace($base, ['_token' => 'invalid']));
    b602Status($browser, 403, 'AREA_CSRF');
    $gates['CSRF_BLOCKED'] = true;
    foreach ([$foreignAssignment, $otherAssignment] as $denied) {
        $browser->request('POST', '/gid/area', array_replace($base, ['assignment' => $denied->id()->toRfc4122()]));
        b602Status($browser, 404, 'ASSIGNMENT_SCOPE');
    }
    foreach ([$closedPeriod, $differentYearPeriod, $foreignPeriod] as $invalidPeriod) {
        $browser->request('POST', '/gid/area', array_replace($base, ['period' => $invalidPeriod->id()->toRfc4122()]));
        b602Status($browser, 422, 'PERIOD_SCOPE');
    }
    foreach ([$foreignRevision, $otherRevision] as $denied) {
        $browser->request('POST', '/gid/area', array_replace($base, ['revision' => $denied->id()->toRfc4122()]));
        b602Status($browser, 404, 'REVISION_SCOPE');
    }
    $browser->request('POST', '/gid/area', array_replace($base, ['action' => 'unknown']));
    b602Status($browser, 400, 'UNKNOWN_ACTION');
    $browser->request('POST', '/gid/area', array_replace($base, ['competencies' => '']));
    b602Status($browser, 422, 'REQUIRED_FIELD');
    $browser->request('POST', '/gid/area', array_replace($base, ['title' => str_repeat('a', 181)]));
    b602Status($browser, 422, 'TITLE_LIMIT');
    $gates['INVALID_CONTEXT_BLOCKED'] = true;

    $browser->request('POST', '/gid/area', $base);
    b602Status($browser, 302, 'FIRST_REVISION_CREATED');
    $browser->request('GET', '/gid/area');
    b602Status($browser, 200, 'AREA_REOPENED');
    b602Require(str_contains(b602Html($browser), 'B602 Energy first'), 'FIRST_REVISION_NOT_RENDERED');

    $verify = new Kernel('test', false);
    $db = b602Manager($verify);
    $persistedUser = $db->find(User::class, $teacherId);
    if (!$persistedUser instanceof User) {
        throw new RuntimeException('TEACHER_NOT_PERSISTED');
    }
    $revisions = $db->getRepository(GidAreaRevision::class)->findBy(['author' => $persistedUser]);
    b602Require(count($revisions) === 1, 'FIRST_REVISION_COUNT');
    $first = $revisions[0];
    b602Require($first->revisionNumber() === 1 && $first->assignment()->id()->toRfc4122() === $assignmentId
        && $first->period()->id()->toRfc4122() === $periodId && $first->content() === areaContent('B602 Energy first'), 'FIRST_REVISION_DATA');
    $firstId = $first->id()->toRfc4122();
    $seriesId = $first->seriesId();
    $verify->shutdown();
    $gates['FIRST_REVISION_PERSISTED'] = true;

    $browser->request('POST', '/gid/area', array_replace($base, ['revision' => $firstId, 'title' => 'B602 Energy second']));
    b602Status($browser, 302, 'SECOND_REVISION_CREATED');
    $browser->request('POST', '/gid/area', array_replace($base, ['revision' => $firstId, 'title' => 'B602 Stale edit']));
    b602Status($browser, 409, 'STALE_REVISION');
    $gates['STALE_REVISION_BLOCKED'] = true;

    $verify = new Kernel('test', false);
    $db = b602Manager($verify);
    $versions = $db->getRepository(GidAreaRevision::class)->findBy(['seriesId' => $seriesId], ['revisionNumber' => 'ASC']);
    b602Require(count($versions) === 2 && $versions[0]->content()['title'] === 'B602 Energy first'
        && $versions[1]->content()['title'] === 'B602 Energy second' && $versions[1]->revisionNumber() === 2, 'IMMUTABLE_VERSION_HISTORY');
    $secondId = $versions[1]->id()->toRfc4122();
    $verify->shutdown();
    $gates['REVISION_HISTORY_PERSISTED'] = true;

    $browser->request('POST', '/gid/area', ['_token' => $token, 'action' => 'reuse', 'revision' => $secondId, 'assignment' => $incompatible->id()->toRfc4122()]);
    b602Status($browser, 422, 'INCOMPATIBLE_SUBJECT_REUSE');
    $browser->request('POST', '/gid/area', ['_token' => $token, 'action' => 'reuse', 'revision' => $firstId, 'assignment' => $sameContext->id()->toRfc4122()]);
    b602Status($browser, 409, 'STALE_REVISION_REUSE');
    $gates['INCOMPATIBLE_REUSE_BLOCKED'] = true;

    $browser->request('POST', '/gid/area', ['_token' => $token, 'action' => 'reuse', 'revision' => $secondId, 'assignment' => $sameContext->id()->toRfc4122()]);
    b602Status($browser, 302, 'DRAFT_CREATED');
    $url = (string) $browser->getResponse()->headers->get('Location');
    b602Require((bool) preg_match('~^/gid/plans/[0-9a-f-]{36}$~', $url), 'DRAFT_REDIRECT');
    $browser->request('GET', $url);
    b602Status($browser, 200, 'DRAFT_REOPENED');
    b602Require(str_contains(b602Html($browser), 'Origen curricular') && str_contains(b602Html($browser), 'B602 Energy second'), 'DRAFT_ORIGIN_NOT_RENDERED');

    $verify = new Kernel('test', false);
    $db = b602Manager($verify);
    $draft = $db->find(GidLessonPlan::class, Uuid::fromString(basename($url)));
    if (!$draft instanceof GidLessonPlan) {
        throw new RuntimeException('DRAFT_NOT_PERSISTED');
    }
    $origin = $draft->areaRevision();
    $expected = areaContent('B602 Energy second');
    b602Require($draft->status() === GidLessonPlan::STATUS_DRAFT && $draft->assignment()->id()->equals($sameContext->id())
        && $draft->title() === $expected['title'] && $draft->objectives() === $expected['outcomes']
        && $draft->activities() === $expected['methodology'] && $draft->assessment() === $expected['criteria']
        && $origin instanceof GidAreaRevision && $origin->id()->toRfc4122() === $secondId, 'DRAFT_ORIGIN_OR_CONTENT');
    b602Require($db->getRepository(GidLessonPlanRevision::class)->count(['plan' => $draft]) === 1, 'DRAFT_REVISION_MISSING');
    $gates['DRAFT_PERSISTED_WITH_ORIGIN'] = true;
    $persistedAssignment = $db->find(TeachingAssignment::class, Uuid::fromString($assignmentId));
    if (!$persistedAssignment instanceof TeachingAssignment) {
        throw new RuntimeException('ASSIGNMENT_NOT_PERSISTED');
    }
    $persistedAssignment->deactivate();
    $db->flush();
    $verify->shutdown();

    $browser->request('GET', '/gid/area');
    b602Status($browser, 200, 'REVOKED_HISTORY');
    b602Require(str_contains(b602Html($browser), 'B602 Energy second')
        && $browser->getCrawler()->filter('form#area-edit-' . $secondId)->count() === 0
        && $browser->getCrawler()->filter('form#area-reuse-' . $secondId)->count() === 0, 'REVOKED_HISTORY_OR_FORM');
    $browser->request('POST', '/gid/area', array_replace($base, ['revision' => $secondId]));
    b602Status($browser, 404, 'REVOKED_EDIT');
    $browser->request('POST', '/gid/area', ['_token' => $token, 'action' => 'reuse', 'revision' => $secondId, 'assignment' => $sameContext->id()->toRfc4122()]);
    b602Status($browser, 422, 'REVOKED_SOURCE_REUSE');
    $gates['REVOKED_SOURCE_READ_ONLY'] = true;
    $foreignBrowser = b602Login($foreignTeacher->email(), $password);
    $foreignBrowser->request('GET', $url);
    b602Status($foreignBrowser, 404, 'FOREIGN_DRAFT');
    $gates['CROSS_TENANT_DRAFT_BLOCKED'] = true;
    $gates['EPHEMERAL_DATABASE_CONFIRMED'] = true;
    $gates['SYNTHETIC_DATA_ONLY'] = true;
    echo json_encode($gates, JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'B602_PROBE_ERROR=' . $error->getMessage() . PHP_EOL);
    exit(2);
} finally {
    $kernel->shutdown();
}
