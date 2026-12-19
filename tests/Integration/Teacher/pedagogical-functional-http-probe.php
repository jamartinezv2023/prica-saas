<?php

declare(strict_types=1);

use App\Academic\Domain\ValueObject\EducationStage;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\{AcademicGrade, AcademicGroup, AcademicPeriod, AcademicYear, Enrollment, SchoolShift, Student, Subject, SubjectArea, TeachingAssignment};
use App\Gid\Infrastructure\Persistence\Doctrine\Entity\{GidPedagogicalEntry};
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\{Role, User, UserRole};
use App\Kernel;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Campus, Institution, Tenant};
use App\Tests\Support\Database\{EffectiveDatabaseGuard, IsolatedDatabaseLease};
use App\Tracking\Domain\Model\TrackingRecord;
use App\Tracking\Domain\ValueObject\TrackingCategory;
use App\Tracking\Infrastructure\Persistence\Doctrine\Mapper\TrackingRecordMapper;
use App\Tracking\Infrastructure\Persistence\Doctrine\Repository\DoctrineTrackingRecordRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Uid\Uuid;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

function b603Require(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function b603Manager(Kernel $kernel): EntityManagerInterface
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

function b603Status(KernelBrowser $browser, int $expected, string $gate): void
{
    $actual = $browser->getResponse()->getStatusCode();
    b603Require($actual === $expected, $gate . '|HTTP=' . $actual);
}

function b603Html(KernelBrowser $browser): string
{
    return (string) $browser->getResponse()->getContent();
}

function b603Token(KernelBrowser $browser, string $selector): string
{
    $node = $browser->getCrawler()->filter($selector);
    b603Require($node->count() > 0, 'CSRF_FORM_MISSING');
    $token = (string) $node->first()->attr('value');
    b603Require($token !== '', 'CSRF_TOKEN_MISSING');
    return $token;
}

function b603Login(string $email, string $password): KernelBrowser
{
    $browser = new KernelBrowser(new Kernel('test', false));
    $browser->request('GET', '/login');
    b603Status($browser, 200, 'LOGIN_FORM');
    $browser->request('POST', '/login', [
        '_username' => $email,
        '_password' => $password,
        '_csrf_token' => b603Token($browser, 'input[name="_csrf_token"]'),
    ]);
    b603Status($browser, 302, 'LOGIN_SUBMIT');
    b603Require(!str_contains((string) $browser->getResponse()->headers->get('Location'), '/login'), 'LOGIN_REJECTED');
    $browser->request('GET', '/dashboard');
    b603Status($browser, 200, 'AUTHENTICATED_DASHBOARD');
    return $browser;
}

/** @return array{Tenant, AcademicGroup, Subject, User, Student} */
function b603Fixture(EntityManagerInterface $em, string $suffix, string $password): array
{
    $tenant = new Tenant('b603-synthetic-' . $suffix, 'B6 Tenant ' . $suffix, 'PRO');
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
    $user = new User($tenant, 'b603-' . $suffix . '@example.test', password_hash($password, PASSWORD_BCRYPT));
    $user->activate();
    $user->confirmPasswordChange();
    $student = new Student($tenant, 'B6-' . $suffix, 'Student' . $suffix, 'Synthetic', 'TI', $suffix === 'A' ? '9910000001' : '9910000002', 'student-' . $suffix . '@example.test');
    $enrollment = new Enrollment($tenant, $student, $group, $today);
    foreach ([$tenant, $institution, $campus, $year, $grade, $shift, $group, $area, $subject, $user, $student, $enrollment] as $entity) {
        $em->persist($entity);
    }
    return [$tenant, $group, $subject, $user, $student];
}

$kernel = new Kernel('test', false);
try {
    IsolatedDatabaseLease::selected();
    $em = b603Manager($kernel);
    $password = bin2hex(random_bytes(24));
    [$tenant, $group, $subject, $teacher, $student] = b603Fixture($em, 'A', $password);
    [$foreignTenant, $foreignGroup, $foreignSubject, $foreignTeacher, $foreignStudent] = b603Fixture($em, 'B', $password);
    $today = new DateTimeImmutable('today');
    $second = new Student($tenant, 'B603-SECOND', 'SecondStudent', 'Synthetic');
    $withdrawn = new Student($tenant, 'B603-WITHDRAWN', 'WithdrawnStudent', 'Synthetic');
    $withdrawnEnrollment = new Enrollment($tenant, $withdrawn, $group, $today);
    $withdrawnEnrollment->withdraw();
    $future = new Student($tenant, 'B603-FUTURE', 'FutureStudent', 'Synthetic');
    $futureEnrollment = new Enrollment($tenant, $future, $group, $today->modify('+1 day'));
    // Additional synthetic history cases recovered from the R6 security contracts.
    $unassignedGroup = new AcademicGroup($tenant, $group->academicYear(), $group->academicGrade(), $group->schoolShift(), 'B603-NO', 'B603 Unassigned group');
    $pastYear = new AcademicYear(
        $tenant,
        (int) $today->format('Y') - 1,
        $today->setDate((int) $today->format('Y') - 1, 1, 1),
        $today->setDate((int) $today->format('Y') - 1, 12, 31)
    );
    $pastYear->activate();
    $expiredGroup = new AcademicGroup($tenant, $pastYear, $group->academicGrade(), $group->schoolShift(), 'B603-PAST', 'B603 Expired group');
    $expiredAssignment = new TeachingAssignment($tenant, $teacher, $subject, $expiredGroup, $pastYear->startsOn(), $pastYear->endsOn());
    $inactiveStudent = new Student($tenant, 'B603-INACTIVE', 'InactiveStudent', 'Synthetic');
    $inactiveStudent->deactivate();
    $outsideStudent = new Student($tenant, 'B603-OUTSIDE', 'OutsideStudent', 'Synthetic');
    $historyRole = Role::tenant($tenant->id(), 'ROLE_PEDAGOGICAL_HISTORY_READER', 'B603 History reader');
    $readerOnly = new User($tenant, 'b603-reader-only@example.test', password_hash($password, PASSWORD_BCRYPT));
    $readerOnly->activate();
    $readerOnly->confirmPasswordChange();
    $other = new User($tenant, 'b603-other@example.test', password_hash($password, PASSWORD_BCRYPT));
    $other->activate();
    $other->confirmPasswordChange();
    $noRole = new User($tenant, 'b603-no-role@example.test', password_hash($password, PASSWORD_BCRYPT));
    $noRole->activate();
    $noRole->confirmPasswordChange();
    $role = Role::tenant($tenant->id(), 'ROLE_TEACHER', 'B603 Teacher');
    $foreignRole = Role::tenant($foreignTenant->id(), 'ROLE_TEACHER', 'B603 Foreign teacher');
    $assignment = new TeachingAssignment($tenant, $teacher, $subject, $group);
    $otherAssignment = new TeachingAssignment($tenant, $other, $subject, $group);
    $noRoleAssignment = new TeachingAssignment($tenant, $noRole, $subject, $group);
    $foreignAssignment = new TeachingAssignment($foreignTenant, $foreignTeacher, $foreignSubject, $foreignGroup);
    $period = new AcademicPeriod($tenant, $group->academicYear(), 1, 'B603 Active period', $today->modify('-3 days'), $today->modify('+3 days'));
    $period->activate();
    $closed = new AcademicPeriod($tenant, $group->academicYear(), 2, 'B603 Closed period', $today->modify('-10 days'), $today->modify('-4 days'));
    $closed->close();
    $foreignPeriod = new AcademicPeriod($foreignTenant, $foreignGroup->academicYear(), 1, 'B603 Foreign period', $today->modify('-3 days'), $today->modify('+3 days'));
    $foreignPeriod->activate();
    foreach ([$second, $withdrawn, $withdrawnEnrollment, $future, $futureEnrollment,
        new Enrollment($tenant, $second, $group, $today), $other, $noRole, $role, $foreignRole,
        new UserRole($tenant, $teacher, $role), new UserRole($tenant, $other, $role),
        new UserRole($foreignTenant, $foreignTeacher, $foreignRole), $assignment, $otherAssignment,
        $noRoleAssignment, $foreignAssignment, $period, $closed, $foreignPeriod] as $entity) {
        $em->persist($entity);
    }
    foreach ([$unassignedGroup, $pastYear, $expiredGroup, $expiredAssignment, $inactiveStudent, $outsideStudent, $historyRole, $readerOnly,
        new Enrollment($tenant, $inactiveStudent, $group, $today),
        new Enrollment($tenant, $outsideStudent, $unassignedGroup, $today),
        new UserRole($tenant, $teacher, $historyRole),
        new UserRole($tenant, $readerOnly, $historyRole)] as $entity) {
        $em->persist($entity);
    }
    $em->flush();
    $tracking = new DoctrineTrackingRecordRepository($em, new TrackingRecordMapper());
    $now = new DateTimeImmutable();
    foreach ([
        [$student, TrackingCategory::PEDAGOGICAL_HISTORY, 'B603 AUTHORIZED HISTORY'],
        [$second, TrackingCategory::PEDAGOGICAL_HISTORY, 'B603 OTHER STUDENT HISTORY'],
        [$student, TrackingCategory::INCLUSION_PIAR, 'B603 PRIVATE PIAR CATEGORY'],
    ] as [$historyStudent, $historyCategory, $historyTitle]) {
        $tracking->save(new TrackingRecord(
            Uuid::v7()->toRfc4122(),
            $tenant->id()->toRfc4122(),
            $historyStudent->id()->toRfc4122(),
            $teacher->id()->toRfc4122(),
            $historyCategory,
            $historyTitle,
            'Synthetic tracking record',
            $now,
            $now
        ));
    }
    $ownEnrollment = $em->getRepository(Enrollment::class)->findOneBy(['student' => $student, 'academicGroup' => $group]);
    if (!$ownEnrollment instanceof Enrollment) {
        throw new RuntimeException('FIXTURE_ENROLLMENT_NOT_FOUND');
    }
    $privateEntry = new GidPedagogicalEntry($otherAssignment, $ownEnrollment, $period, $other, 'ASSESSMENT', 'B603 OTHER PRIVATE', null);
    $em->persist($privateEntry);
    $em->flush();
    $privateId = $privateEntry->id()->toRfc4122();
    $assignmentId = $assignment->id()->toRfc4122();
    $studentId = $student->id()->toRfc4122();
    $secondId = $second->id()->toRfc4122();
    $periodId = $period->id()->toRfc4122();
    $teacherId = $teacher->id();
    $kernel->shutdown();
    $gates = [];

    $anonymous = new KernelBrowser(new Kernel('test', false));
    $anonymous->request('POST', '/gid/pedagogical');
    b603Status($anonymous, 302, 'ANONYMOUS_INDIVIDUAL');
    $anonymous->request('POST', '/gid/collective');
    b603Status($anonymous, 302, 'ANONYMOUS_COLLECTIVE');
    $unprivileged = b603Login($noRole->email(), $password);
    foreach (['/gid/pedagogical','/gid/collective'] as $route) {
        $unprivileged->request('POST', $route, ['assignment' => $noRoleAssignment->id()->toRfc4122(), 'student' => $studentId]);
        b603Status($unprivileged, 403, 'NO_ROLE');
    }
    $gates['ROLE_GUARD'] = true;
    $browser = b603Login($teacher->email(), $password);
    // Exact group and student selections; private category and foreign data stay hidden.
    $groupId = $group->id()->toRfc4122();
    $historyUrl = '/pedagogical-history';
    $unprivileged->request('GET', $historyUrl);
    b603Status($unprivileged, 403, 'HISTORY_ROLE_REQUIRED');
    $reader = b603Login($readerOnly->email(), $password);
    $reader->request('GET', $historyUrl);
    b603Status($reader, 200, 'HISTORY_READER_WITHOUT_ASSIGNMENT');
    b603Require($reader->getCrawler()->filter('#group_id option')->count() === 1, 'HISTORY_READER_GROUP_LEAK');
    $reader->request('GET', $historyUrl, ['group_id' => $groupId]);
    b603Status($reader, 404, 'HISTORY_READER_DIRECT_SCOPE');
    $browser->request('GET', $historyUrl);
    b603Status($browser, 200, 'HISTORY_GROUPS');
    b603Require($browser->getCrawler()->filter('#group_id option')->count() === 2, 'HISTORY_GROUP_SCOPE');
    foreach ([$unassignedGroup->id()->toRfc4122(), $expiredGroup->id()->toRfc4122(), $foreignGroup->id()->toRfc4122(),
        Uuid::v4()->toRfc4122(), 'not-a-uuid'] as $invalidGroup) {
        $browser->request('GET', $historyUrl, ['group_id' => $invalidGroup]);
        b603Status($browser, 404, 'HISTORY_DIRECT_GROUP_SCOPE');
    }
    $browser->request('GET', $historyUrl, ['group_id' => $groupId]);
    b603Status($browser, 200, 'HISTORY_STUDENT_OPTIONS');
    b603Require($browser->getCrawler()->filter('#student_id option')->count() === 3, 'HISTORY_STUDENT_OPTIONS_SCOPE');
    foreach ([$withdrawn->id()->toRfc4122(), $future->id()->toRfc4122(), $inactiveStudent->id()->toRfc4122(),
        $outsideStudent->id()->toRfc4122(), $foreignStudent->id()->toRfc4122(), Uuid::v4()->toRfc4122(),
        'not-a-uuid'] as $invalidStudent) {
        $browser->request('GET', $historyUrl, ['group_id' => $groupId, 'student_id' => $invalidStudent]);
        b603Status($browser, 404, 'HISTORY_DIRECT_STUDENT_SCOPE');
    }
    $browser->request('GET', $historyUrl, ['group_id' => $groupId, 'student_id' => $studentId]);
    b603Status($browser, 200, 'HISTORY_AUTHORIZED_READ');
    $historyHtml = b603Html($browser);
    b603Require(str_contains($historyHtml, 'B603 AUTHORIZED HISTORY')
        && !str_contains($historyHtml, 'B603 OTHER STUDENT HISTORY')
        && !str_contains($historyHtml, 'B603 PRIVATE PIAR CATEGORY'), 'HISTORY_RECORD_SCOPE');
    b603Require(str_contains((string) $browser->getResponse()->headers->get('Cache-Control'), 'no-store')
        && $browser->getResponse()->headers->get('Referrer-Policy') === 'no-referrer', 'HISTORY_PRIVATE_HEADERS');
    $gates['R6_HISTORY_ISOLATION'] = true;
    $browser->request('GET', '/gid');
    b603Status($browser, 200, 'WORKSPACE');
    $collectiveToken = b603Token($browser, 'form[action="/gid/collective"] input[name="_token"]');
    $filterToken = b603Token($browser, 'form[action="/gid"] input[name="_token"]');
    $browser->request('POST', '/gid', ['_token' => $filterToken,'assignment' => $assignmentId,'student' => $studentId]);
    b603Status($browser, 200, 'STUDENT_WORKSPACE');
    $token = b603Token($browser, 'form[action="/gid/pedagogical"] input[name="_token"]');
    $view = ['_token' => $token,'assignment' => $assignmentId,'student' => $studentId];
    $browser->request('POST', '/gid/pedagogical', $view);
    b603Status($browser, 200, 'INDIVIDUAL_FORM');
    $html = b603Html($browser);
    b603Require(str_contains($html, 'B603 Active period') && !str_contains($html, 'B603 Closed period')
        && !str_contains($html, 'B603 Foreign period') && !str_contains($html, 'B603 OTHER PRIVATE'), 'INDIVIDUAL_CONTEXT');
    b603Require(str_contains((string) $browser->getResponse()->headers->get('Cache-Control'), 'no-store'), 'HISTORY_CACHE_POLICY');
    $gates['INDIVIDUAL_CONTEXT'] = true;
    $base = $view + ['action' => 'save','period' => $periodId,'kind' => 'ASSESSMENT','parent' => '','content' => 'B603 formative assessment'];
    $browser->request('POST', '/gid/pedagogical', array_replace($base, ['_token' => 'invalid']));
    b603Status($browser, 403, 'INDIVIDUAL_CSRF');
    foreach ([$otherAssignment,$foreignAssignment] as $denied) {
        $browser->request('POST', '/gid/pedagogical', array_replace($base, ['assignment' => $denied->id()->toRfc4122()]));
        b603Status($browser, 404, 'ASSIGNMENT_SCOPE');
    }
    foreach ([$foreignStudent,$withdrawn,$future] as $denied) {
        $browser->request('POST', '/gid/pedagogical', array_replace($base, ['student' => $denied->id()->toRfc4122()]));
        b603Status($browser, 404, 'ENROLLMENT_SCOPE');
    }
    foreach ([$closed,$foreignPeriod] as $denied) {
        $browser->request('POST', '/gid/pedagogical', array_replace($base, ['period' => $denied->id()->toRfc4122()]));
        b603Status($browser, 404, 'PERIOD_SCOPE');
    }
    $browser->request('POST', '/gid/pedagogical', array_replace($base, ['action' => 'delete']));
    b603Status($browser, 400, 'UNKNOWN_ACTION');
    $browser->request('POST', '/gid/pedagogical', array_replace($base, ['kind' => 'ALERT','parent' => $privateId]));
    b603Status($browser, 404, 'FOREIGN_PARENT');
    foreach ([['kind' => 'OUTCOME'],['content' => ''],['content' => str_repeat('x', 12001)]] as $invalid) {
        $browser->request('POST', '/gid/pedagogical', array_replace($base, $invalid));
        b603Status($browser, 422, 'SEMANTIC_VALIDATION');
    }
    $gates['INDIVIDUAL_INVALID_BLOCKED'] = true;
    $parent = '';
    $ids = [];
    foreach (['ASSESSMENT','ALERT','INTERVENTION','OUTCOME'] as $kind) {
        $browser->request('POST', '/gid/pedagogical', array_replace($base, ['kind' => $kind,'parent' => $parent,'content' => 'B603 ' . $kind]));
        b603Status($browser, 303, 'PERSIST_' . $kind);
        $browser->request('POST', '/gid/pedagogical', $view);
        b603Status($browser, 200, 'REOPEN_' . $kind);
        b603Require(str_contains(b603Html($browser), 'B603 ' . $kind), 'HISTORY_' . $kind);
        $verify = new Kernel('test', false);
        $db = b603Manager($verify);
        $persistedTeacher = $db->find(User::class, $teacherId);
        if (!$persistedTeacher instanceof User) {
            throw new RuntimeException('TEACHER_NOT_FOUND');
        }
        $rows = $db->getRepository(GidPedagogicalEntry::class)->findBy(['author' => $persistedTeacher,'kind' => $kind]);
        b603Require(count($rows) === 1, 'EXACT_INDIVIDUAL_COUNT');
        $row = $rows[0];
        b603Require($row->assignment()->id()->toRfc4122() === $assignmentId
            && $row->enrollment()->student()->id()->toRfc4122() === $studentId
            && $row->period()->id()->toRfc4122() === $periodId
            && $row->author()->id()->equals($teacherId)
            && ($row->parent()?->id()->toRfc4122() ?? '') === $parent
            && $row->content() === 'B603 ' . $kind, 'PERSISTED_CONTEXT_' . $kind);
        $parent = $row->id()->toRfc4122();
        $ids[] = $parent;
        $verify->shutdown();
    }
    $gates['CHAIN_PERSISTED'] = true;
    $browser->request('POST', '/gid/pedagogical', array_replace($base, ['student' => $secondId,'kind' => 'ALERT','parent' => $ids[0]]));
    b603Status($browser, 404, 'CROSS_STUDENT_PARENT');
    $browser->request('POST', '/gid/pedagogical', array_replace($base, ['kind' => 'OUTCOME','parent' => $ids[0]]));
    b603Status($browser, 422, 'WRONG_PARENT_KIND');
    $gates['CHAIN_CONTEXT_BLOCKED'] = true;
    $collective = ['_token' => $collectiveToken,'assignment' => $assignmentId];
    $browser->request('POST', '/gid/collective', $collective);
    b603Status($browser, 200, 'COLLECTIVE_FORM');
    $html = b603Html($browser);
    b603Require(str_contains($html, $studentId) && str_contains($html, $secondId)
        && !str_contains($html, $withdrawn->id()->toRfc4122()) && !str_contains($html, $future->id()->toRfc4122())
        && !str_contains($html, $foreignStudent->id()->toRfc4122()) && !str_contains($html, 'B603 Closed period'), 'COLLECTIVE_CONTEXT');
    $gates['COLLECTIVE_CONTEXT'] = true;
    $batch = $collective + ['action' => 'save','students' => [$studentId,$secondId],'period' => $periodId,'category' => 'ACADEMIC','title' => 'B603 Collective','goal' => 'Improve evidence','content' => 'Synthetic common description'];
    $browser->request('POST', '/gid/collective', array_replace($batch, ['_token' => 'invalid']));
    b603Status($browser, 403, 'COLLECTIVE_CSRF');
    foreach ([$otherAssignment,$foreignAssignment] as $denied) {
        $browser->request('POST', '/gid/collective', array_replace($batch, ['assignment' => $denied->id()->toRfc4122()]));
        b603Status($browser, 404, 'COLLECTIVE_ASSIGNMENT_SCOPE');
    }
    foreach ([[$studentId,$foreignStudent->id()->toRfc4122()],[$studentId,$withdrawn->id()->toRfc4122()],[$studentId,$studentId],[]] as $selection) {
        $browser->request('POST', '/gid/collective', array_replace($batch, ['students' => $selection]));
        b603Status($browser, 404, 'INVALID_BATCH_SELECTION');
    }
    $browser->request('POST', '/gid/collective', array_replace($batch, ['period' => $closed->id()->toRfc4122()]));
    b603Status($browser, 404, 'COLLECTIVE_CLOSED_PERIOD');
    $browser->request('POST', '/gid/collective', array_replace($batch, ['title' => '']));
    b603Status($browser, 422, 'COLLECTIVE_REQUIRED_TITLE');
    $verify = new Kernel('test', false);
    $db = b603Manager($verify);
    $persistedTeacher = $db->find(User::class, $teacherId);
    if (!$persistedTeacher instanceof User) {
        throw new RuntimeException('TEACHER_MISSING');
    }
    b603Require($db->getRepository(GidPedagogicalEntry::class)->count(['author' => $persistedTeacher]) === 4, 'INVALID_BATCH_PARTIAL_WRITE');
    $verify->shutdown();
    $gates['INVALID_BATCH_ATOMIC'] = true;
    $browser->request('POST', '/gid/collective', $batch);
    b603Status($browser, 303, 'COLLECTIVE_SAVED');
    $verify = new Kernel('test', false);
    $db = b603Manager($verify);
    $persistedTeacher = $db->find(User::class, $teacherId);
    if (!$persistedTeacher instanceof User) {
        throw new RuntimeException('TEACHER_MISSING');
    }
    $rows = $db->getRepository(GidPedagogicalEntry::class)->findBy(['author' => $persistedTeacher]);
    b603Require(count($rows) === 6, 'BATCH_COUNT');
    $selected = [];
    foreach ($rows as $row) {
        if (str_contains($row->content(), 'B603 Collective')) {
            b603Require($row->kind() === 'ASSESSMENT' && $row->parent() === null
                && $row->assignment()->id()->toRfc4122() === $assignmentId
                && $row->period()->id()->toRfc4122() === $periodId, 'BATCH_CONTEXT');
            $selected[] = $row->enrollment()->student()->id()->toRfc4122();
        }
    }
    sort($selected);
    $expected = [$studentId,$secondId];
    sort($expected);
    b603Require($selected === $expected, 'BATCH_EXACT_RECIPIENTS');
    $verify->shutdown();
    foreach ([$studentId,$secondId] as $sid) {
        $browser->request('POST', '/gid/pedagogical', array_replace($view, ['student' => $sid]));
        b603Status($browser, 200, 'BATCH_HISTORY_REOPEN');
        b603Require(str_contains(b603Html($browser), 'B603 Collective'), 'BATCH_HISTORY_VISIBLE');
    }
    $gates['COLLECTIVE_PERSISTED'] = true;
    $verify = new Kernel('test', false);
    $db = b603Manager($verify);
    $persistedAssignment = $db->find(TeachingAssignment::class, Uuid::fromString($assignmentId));
    if (!$persistedAssignment instanceof TeachingAssignment) {
        throw new RuntimeException('ASSIGNMENT_MISSING');
    }
    $persistedAssignment->deactivate();
    $db->flush();
    $verify->shutdown();
    $browser->request('POST', '/gid/pedagogical', $view);
    b603Status($browser, 404, 'REVOKED_INDIVIDUAL_READ');
    $browser->request('POST', '/gid/pedagogical', $base);
    b603Status($browser, 404, 'REVOKED_INDIVIDUAL_WRITE');
    $browser->request('POST', '/gid/collective', $batch);
    b603Status($browser, 404, 'REVOKED_COLLECTIVE_WRITE');
    $browser->request('GET', $historyUrl, ['group_id' => $groupId,'student_id' => $studentId]);
    b603Status($browser, 404, 'R6_HISTORY_REVOKED_ASSIGNMENT');
    $gates['R6_HISTORY_REVOCATION'] = true;
    $gates['REVOKED_ASSIGNMENT_BLOCKED'] = true;
    $gates['SYNTHETIC_DATA_ONLY'] = true;
    $gates['EPHEMERAL_DATABASE_CONFIRMED'] = true;
    echo json_encode($gates, JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'B603_PROBE_ERROR=' . $error->getMessage() . PHP_EOL);
    exit(2);
} finally {
    $kernel->shutdown();
}
