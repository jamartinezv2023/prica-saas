<?php

declare(strict_types=1);

use App\Academic\Domain\ValueObject\EducationStage;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\{AcademicGrade, AcademicGroup, AcademicPeriod, AcademicYear, Enrollment, SchoolShift, Student, Subject, SubjectArea, TeachingAssignment};
use App\Gid\Infrastructure\Persistence\Doctrine\Entity\{GidPedagogicalEntry};
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\{Role, User, UserRole};
use App\Kernel;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Campus, Institution, Tenant};
use App\Tests\Support\Database\{EffectiveDatabaseGuard, IsolatedDatabaseLease};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Uid\Uuid;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

function b604Require(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function b604Manager(Kernel $kernel): EntityManagerInterface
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

function b604Status(KernelBrowser $browser, int $expected, string $gate): void
{
    $actual = $browser->getResponse()->getStatusCode();
    b604Require($actual === $expected, $gate . '|HTTP=' . $actual);
}

function b604Html(KernelBrowser $browser): string
{
    return (string) $browser->getResponse()->getContent();
}

function b604Token(KernelBrowser $browser, string $selector): string
{
    $node = $browser->getCrawler()->filter($selector);
    b604Require($node->count() > 0, 'CSRF_FORM_MISSING');
    $token = (string) $node->first()->attr('value');
    b604Require($token !== '', 'CSRF_TOKEN_MISSING');
    return $token;
}

function b604Login(string $email, string $password): KernelBrowser
{
    $browser = new KernelBrowser(new Kernel('test', false));
    $browser->request('GET', '/login');
    b604Status($browser, 200, 'LOGIN_FORM');
    $browser->request('POST', '/login', [
        '_username' => $email,
        '_password' => $password,
        '_csrf_token' => b604Token($browser, 'input[name="_csrf_token"]'),
    ]);
    b604Status($browser, 302, 'LOGIN_SUBMIT');
    b604Require(!str_contains((string) $browser->getResponse()->headers->get('Location'), '/login'), 'LOGIN_REJECTED');
    $browser->request('GET', '/dashboard');
    b604Status($browser, 200, 'AUTHENTICATED_DASHBOARD');
    return $browser;
}

/** @return array{Tenant, AcademicGroup, Subject, User, Student} */
function b604Fixture(EntityManagerInterface $em, string $suffix, string $password): array
{
    $tenant = new Tenant('b604-synthetic-' . $suffix, 'B6 Tenant ' . $suffix, 'PRO');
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
    $user = new User($tenant, 'b604-' . $suffix . '@example.test', password_hash($password, PASSWORD_BCRYPT));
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
    $em = b604Manager($kernel);
    $password = bin2hex(random_bytes(24));
    [$tenant, $group, $subject, $teacher, $student] = b604Fixture($em, 'A', $password);
    [$foreignTenant, $foreignGroup, $foreignSubject, $foreignTeacher, $foreignStudent] = b604Fixture($em, 'B', $password);
    $today = new DateTimeImmutable('today');
    $second = new Student($tenant, 'B604-SECOND', 'SecondStudent', 'Synthetic');
    $withdrawn = new Student($tenant, 'B604-WITHDRAWN', 'WithdrawnStudent', 'Synthetic');
    $withdrawnEnrollment = new Enrollment($tenant, $withdrawn, $group, $today);
    $withdrawnEnrollment->withdraw();
    $future = new Student($tenant, 'B604-FUTURE', 'FutureStudent', 'Synthetic');
    $futureEnrollment = new Enrollment($tenant, $future, $group, $today->modify('+1 day'));
    $other = new User($tenant, 'b604-other@example.test', password_hash($password, PASSWORD_BCRYPT));
    $other->activate();
    $other->confirmPasswordChange();
    $noRole = new User($tenant, 'b604-no-role@example.test', password_hash($password, PASSWORD_BCRYPT));
    $noRole->activate();
    $noRole->confirmPasswordChange();
    $role = Role::tenant($tenant->id(), 'ROLE_TEACHER', 'B604 Teacher');
    $foreignRole = Role::tenant($foreignTenant->id(), 'ROLE_TEACHER', 'B604 Foreign teacher');
    $assignment = new TeachingAssignment($tenant, $teacher, $subject, $group);
    $otherAssignment = new TeachingAssignment($tenant, $other, $subject, $group);
    $noRoleAssignment = new TeachingAssignment($tenant, $noRole, $subject, $group);
    $foreignAssignment = new TeachingAssignment($foreignTenant, $foreignTeacher, $foreignSubject, $foreignGroup);
    $period = new AcademicPeriod($tenant, $group->academicYear(), 1, 'B604 Active period', $today->modify('-3 days'), $today->modify('+3 days'));
    $period->activate();
    $closed = new AcademicPeriod($tenant, $group->academicYear(), 2, 'B604 Closed period', $today->modify('-10 days'), $today->modify('-4 days'));
    $closed->close();
    $foreignPeriod = new AcademicPeriod($foreignTenant, $foreignGroup->academicYear(), 1, 'B604 Foreign period', $today->modify('-3 days'), $today->modify('+3 days'));
    $foreignPeriod->activate();
    foreach ([$second, $withdrawn, $withdrawnEnrollment, $future, $futureEnrollment,
        new Enrollment($tenant, $second, $group, $today), $other, $noRole, $role, $foreignRole,
        new UserRole($tenant, $teacher, $role), new UserRole($tenant, $other, $role),
        new UserRole($foreignTenant, $foreignTeacher, $foreignRole), $assignment, $otherAssignment,
        $noRoleAssignment, $foreignAssignment, $period, $closed, $foreignPeriod] as $entity) {
        $em->persist($entity);
    }
    $em->flush();
    $ownEnrollment = $em->getRepository(Enrollment::class)->findOneBy(['student' => $student, 'academicGroup' => $group]);
    if (!$ownEnrollment instanceof Enrollment) {
        throw new RuntimeException('FIXTURE_ENROLLMENT_NOT_FOUND');
    }
    $privateEntry = new GidPedagogicalEntry($otherAssignment, $ownEnrollment, $period, $other, 'ASSESSMENT', '[Mejoramiento] B604 OTHER PRIVATE', null);
    $em->persist($privateEntry);
    $em->persist(new GidPedagogicalEntry($assignment, $ownEnrollment, $period, $teacher, 'ASSESSMENT', '[Mejoramiento] B604 OWN LEGACY', null));
    $em->flush();
    $privateId = $privateEntry->id()->toRfc4122();
    $assignmentId = $assignment->id()->toRfc4122();
    $studentId = $student->id()->toRfc4122();
    $secondId = $second->id()->toRfc4122();
    $periodId = $period->id()->toRfc4122();
    $teacherId = $teacher->id();
    $db = $em->getConnection();
    $foreignRecord = Uuid::v7()->toRfc4122();
    $db->insert('gid_work_records', ['id' => $foreignRecord, 'tenant_id' => $foreignTenant->id()->toRfc4122(), 'author_id' => $foreignTeacher->id()->toRfc4122(), 'assignment_id' => $foreignAssignment->id()->toRfc4122(), 'period_id' => $foreignPeriod->id()->toRfc4122(), 'category' => 'IMPROVEMENT', 'scope' => 'group', 'title' => 'B604 FOREIGN WORK', 'description' => 'Synthetic fixture', 'goal' => '', 'details' => '{}', 'created_at' => $today->format('Y-m-d H:i:s')]);
    $tenantId = $tenant->id()->toRfc4122();
    $ownEnrollmentId = $ownEnrollment->id()->toRfc4122();
    $secondEnrollment = $em->getRepository(Enrollment::class)->findOneBy(['student' => $second,'academicGroup' => $group]);
    if (!$secondEnrollment instanceof Enrollment) {
        throw new RuntimeException('SECOND_ENROLLMENT_MISSING');
    }
    $secondEnrollmentId = $secondEnrollment->id()->toRfc4122();
    $kernel->shutdown();
    $gates = [];

    $route = '/gid/module/IMPROVEMENT';
    $page = $route . '?assignment=' . $assignmentId;
    $anonymous = new KernelBrowser(new Kernel('test', false));
    $anonymous->request('GET', $route);
    b604Status($anonymous, 302, 'ANONYMOUS');
    $unprivileged = b604Login($noRole->email(), $password);
    $unprivileged->request('GET', $route);
    b604Status($unprivileged, 403, 'NO_ROLE');
    $gates['ROLE_GUARD'] = true;

    $browser = b604Login($teacher->email(), $password);
    $browser->request('GET', $page);
    b604Status($browser, 200, 'FORM');
    $html = b604Html($browser);
    b604Require(str_contains($html, $studentId) && str_contains($html, $secondId) && str_contains($html, 'B604 Active period'), 'CONTEXT_MISSING');
    b604Require(!str_contains($html, $foreignStudent->id()->toRfc4122()) && !str_contains($html, $withdrawn->id()->toRfc4122()) && !str_contains($html, $future->id()->toRfc4122()), 'DENIED_STUDENT_VISIBLE');
    b604Require(str_contains($html, 'B604 OWN LEGACY') && !str_contains($html, 'B604 OTHER PRIVATE') && !str_contains($html, 'B604 FOREIGN WORK'), 'HISTORY_SCOPE');
    b604Require(!str_contains($html, 'B604 Closed period') && !str_contains($html, 'B604 Foreign period'), 'PERIOD_SCOPE');
    $gates['CONTEXT_AND_LEGACY_READ'] = true;
    $token = b604Token($browser, 'form#module-entry input[name="_token"]');
    b604Require($browser->getCrawler()->filter('form#module-entry textarea[name="strategy"]')->count() === 1 && $browser->getCrawler()->filter('form#module-entry input[name="action"]')->count() === 1, 'DISPATCH_FIELD_COLLISION');
    $base = ['_token' => $token,'assignment' => $assignmentId,'action' => 'save','period' => $periodId,
        'scope' => 'selected','students' => [$studentId,$secondId],'title' => 'B604 Recovery Plan',
        'content' => 'Initial learning evidence','goal' => 'Review after targeted practice',
        'objective' => 'Apply conservation of energy','result' => 'Pending evaluation',
        'diagnosis' => 'Diagnostic exercise with misconceptions','competency' => 'Explain transformations of energy',
        'criteria' => 'Solve and explain three problems','resources' => 'Guided exercise and simulation',
        'responsible' => 'Teacher and learners','schedule' => 'Guided practice during active period',
        'plan_status' => 'PLANNED','plan_outcome' => 'PENDING','review_date' => $today->format('Y-m-d')];
    // The existing module uses "action" for dispatch; improvement strategy must be a separate field.
    $base['strategy'] = 'Worked examples and feedback';
    foreach ([
        ['_token' => 'invalid'],
        ['assignment' => $otherAssignment->id()->toRfc4122()],
        ['assignment' => $foreignAssignment->id()->toRfc4122()],
        ['students' => [$studentId,$foreignStudent->id()->toRfc4122()]],
        ['students' => [$studentId,$studentId]],
        ['period' => $closed->id()->toRfc4122()],
        ['period' => $foreignPeriod->id()->toRfc4122()],
        ['plan_status' => 'COMPLETED','plan_outcome' => 'ACHIEVED'],
        ['review_date' => $today->modify('+15 days')->format('Y-m-d')],
        ['scope' => 'group'],
        ['diagnosis' => ''],
    ] as $i => $invalid) {
        $browser->request('POST', $route, array_replace($base, $invalid));
        b604Status($browser, $i === 0 ? 403 : ($i <= 4 ? 404 : 422), 'INVALID_' . $i);
    }
    $missingStatus = $base;
    unset($missingStatus['plan_status']);
    $browser->request('POST', $route, $missingStatus);
    b604Status($browser, 422, 'MISSING_PLAN_STATUS');
    $verify = new Kernel('test', false);
    $em = b604Manager($verify);
    $db = $em->getConnection();
    b604Require((int) $db->fetchOne('SELECT COUNT(*) FROM gid_work_records WHERE author_id=?', [$teacherId->toRfc4122()]) === 0, 'INVALID_WRITE');
    $verify->shutdown();
    $gates['INVALID_CONTEXT_ATOMIC'] = true;

    $browser->request('POST', $route, $base);
    b604Status($browser, 303, 'CREATE');
    $browser->request('GET', $page);
    b604Status($browser, 200, 'REOPEN');
    b604Require(str_contains(b604Html($browser), 'B604 Recovery Plan') && str_contains(b604Html($browser), 'Worked examples and feedback'), 'PLAN_NOT_VISIBLE');
    $verify = new Kernel('test', false);
    $em = b604Manager($verify);
    $db = $em->getConnection();
    $row = $db->fetchAssociative('SELECT * FROM gid_work_records WHERE author_id=? AND category=?', [$teacherId->toRfc4122(),'IMPROVEMENT']);
    if ($row === false) {
        throw new RuntimeException('PLAN_MISSING');
    }
    $record = (string) $row['id'];
    $details = json_decode((string) $row['details'], true, 512, JSON_THROW_ON_ERROR);
    b604Require($row['tenant_id'] === $tenantId && $row['assignment_id'] === $assignmentId && $row['period_id'] === $periodId && $row['scope'] === 'selected' && $details['plan_status'] === 'PLANNED', 'PERSISTED_CONTEXT');
    b604Require($details['diagnosis'] === $base['diagnosis'] && $details['action'] === $base['strategy'], 'PERSISTED_CONTENT');
    $participants = $db->fetchFirstColumn('SELECT enrollment_id FROM gid_work_participants WHERE record_id=? ORDER BY enrollment_id', [$record]);
    $expected = [$ownEnrollmentId,$secondEnrollmentId];
    sort($expected);
    b604Require($participants === $expected, 'PERSISTED_PARTICIPANTS');
    $verify->shutdown();
    $gates['PLAN_AND_PARTICIPANTS_PERSISTED'] = true;

    $edit = $page . '&edit=' . $record;
    $browser->request('GET', $edit);
    b604Status($browser, 200, 'EDIT_FORM');
    $revision = b604Token($browser, 'form#module-entry input[name="revision"]');
    $update = array_replace($base, ['action' => 'update','record' => $record,'revision' => $revision,'plan_status' => 'IN_PROGRESS','result' => 'Practice completed; progress observed']);
    foreach ([
        ['record' => $foreignRecord],
        ['students' => [$studentId]],
        ['scope' => 'individual','students' => [$studentId]],
        ['plan_status' => 'COMPLETED','plan_outcome' => 'ACHIEVED'],
        ['plan_outcome' => 'ACHIEVED'],
        ['revision' => str_repeat('0', 64)],
    ] as $i => $invalid) {
        $browser->request('POST', $route, array_replace($update, $invalid));
        b604Status($browser, $i === 0 ? 404 : ($i === 5 ? 409 : 422), 'BAD_UPDATE_' . $i);
    }
    $browser->request('POST', $route, $update);
    b604Status($browser, 303, 'START_PROGRESS');
    $browser->request('POST', $route, $update);
    b604Status($browser, 409, 'STALE_REVISION');
    $browser->request('GET', $edit);
    b604Status($browser, 200, 'EDIT_PROGRESS');
    $revision2 = b604Token($browser, 'form#module-entry input[name="revision"]');
    b604Require($revision !== $revision2, 'REVISION_UNCHANGED');
    $gates['TRANSITIONS_AND_CONCURRENCY'] = true;
    $completed = array_replace($update, ['revision' => $revision2,'plan_status' => 'COMPLETED','plan_outcome' => 'PARTIAL','result' => 'Two problems solved and explained; third needs support']);
    $browser->request('POST', $route, array_replace($completed, ['plan_outcome' => 'PENDING']));
    b604Status($browser, 422, 'PENDING_CLOSURE');
    $browser->request('POST', $route, $completed);
    b604Status($browser, 303, 'COMPLETE_PLAN');
    $browser->request('GET', $page);
    b604Status($browser, 200, 'CLOSED_LIST');
    $html = b604Html($browser);
    b604Require(str_contains($html, 'Evaluado y cerrado') && str_contains($html, 'Parcialmente alcanzado') && str_contains($html, 'Versiones anteriores'), 'CLOSED_HISTORY');
    $browser->request('GET', $edit);
    b604Status($browser, 404, 'CLOSED_EDIT');
    $verify = new Kernel('test', false);
    $em = b604Manager($verify);
    $db = $em->getConnection();
    $row = $db->fetchAssociative('SELECT * FROM gid_work_records WHERE id=?', [$record]);
    if ($row === false) {
        throw new RuntimeException('CLOSED_PLAN_MISSING');
    }
    $details = json_decode((string) $row['details'], true, 512, JSON_THROW_ON_ERROR);
    b604Require($details['plan_status'] === 'COMPLETED' && $details['plan_outcome'] === 'PARTIAL' && count($details['_history']) === 2 && $details['_history'][0]['details']['plan_status'] === 'PLANNED' && $details['_history'][1]['details']['plan_status'] === 'IN_PROGRESS', 'PERSISTED_REVISION_HISTORY');
    b604Require($details['result'] === $completed['result'] && $db->fetchFirstColumn('SELECT enrollment_id FROM gid_work_participants WHERE record_id=? ORDER BY enrollment_id', [$record]) === $expected, 'CLOSED_RESULT_OR_PARTICIPANTS');
    $ordered = [];
    foreach (['id','title','description','goal','details','scope','created_at','period_id'] as $key) {
        $ordered[$key] = $row[$key] ?? null;
    }
    $closedRevision = hash('sha256', json_encode($ordered, JSON_THROW_ON_ERROR));
    $verify->shutdown();
    $browser->request('POST', $route, array_replace($completed, ['revision' => $closedRevision]));
    b604Status($browser, 422, 'FINAL_WRITE_IMMUTABLE');
    $gates['CLOSED_WITH_HISTORY'] = true;

    foreach ([
        ['scope' => 'individual','students' => [$studentId],'title' => 'B604 Individual'],
        ['scope' => 'group','students' => [],'title' => 'B604 Group'],
    ] as $variation) {
        $browser->request('POST', $route, array_replace($base, $variation));
        b604Status($browser, 303, 'ALTERNATE_SCOPE');
    }
    $verify = new Kernel('test', false);
    $em = b604Manager($verify);
    $db = $em->getConnection();
    $records = $db->fetchAllAssociative('SELECT id,scope FROM gid_work_records WHERE author_id=? ORDER BY scope', [$teacherId->toRfc4122()]);
    b604Require(count($records) === 3, 'SCOPE_COUNT');
    foreach ($records as $work) {
        $count = (int) $db->fetchOne('SELECT COUNT(*) FROM gid_work_participants WHERE record_id=?', [$work['id']]);
        b604Require($count === match ($work['scope']) {
            'individual' => 1,'selected' => 2,'group' => 0,default => -1
        }, 'SCOPE_PARTICIPANTS');
    }
    $verify->shutdown();
    $gates['INDIVIDUAL_GROUP_SCOPE'] = true;
    $browser->request('GET', $route . '?assignment=' . $foreignAssignment->id()->toRfc4122());
    b604Status($browser, 404, 'FOREIGN_READ');
    $browser->request('GET', $page . '&edit=' . $foreignRecord);
    b604Status($browser, 404, 'FOREIGN_EDIT');
    $gates['FOREIGN_ACCESS_BLOCKED'] = true;
    $verify = new Kernel('test', false);
    $em = b604Manager($verify);
    $revoked = $em->find(TeachingAssignment::class, Uuid::fromString($assignmentId));
    if (!$revoked instanceof TeachingAssignment) {
        throw new RuntimeException('ASSIGNMENT_MISSING');
    }
    $revoked->deactivate();
    $em->flush();
    $verify->shutdown();
    $browser->request('GET', $page);
    b604Status($browser, 404, 'REVOKED_READ');
    $browser->request('POST', $route, $base);
    b604Status($browser, 404, 'REVOKED_WRITE');
    $gates['REVOKED_ASSIGNMENT_BLOCKED'] = true;
    echo json_encode($gates, JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'B604_PROBE_ERROR=' . $error->getMessage() . PHP_EOL);
    exit(2);
} finally {
    $kernel->shutdown();
}
