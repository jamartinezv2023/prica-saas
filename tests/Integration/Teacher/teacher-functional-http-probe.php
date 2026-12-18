<?php

declare(strict_types=1);

use App\Academic\Application\Security\TeacherAssignmentAccessPolicy;
use App\Academic\Domain\ValueObject\EducationStage;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\{AcademicGrade, AcademicGroup, AcademicYear, Enrollment, SchoolShift, Student, Subject, SubjectArea, TeachingAssignment};
use App\Gid\Infrastructure\Persistence\Doctrine\Entity\{GidLessonPlan, GidLessonPlanRevision, GidWeeklyFollowUp, GidWeeklyFollowUpRevision};
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\{Role, User, UserRole};
use App\Kernel;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Campus, Institution, Tenant};
use App\Tests\Support\Database\{EffectiveDatabaseGuard, IsolatedDatabaseLease};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Uid\Uuid;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

function b6Require(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function b6Manager(Kernel $kernel): EntityManagerInterface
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

function b6Status(KernelBrowser $browser, int $expected, string $gate): void
{
    $actual = $browser->getResponse()->getStatusCode();
    b6Require($actual === $expected, $gate . '|HTTP=' . $actual);
}

function b6Html(KernelBrowser $browser): string
{
    return (string) $browser->getResponse()->getContent();
}

function b6Token(KernelBrowser $browser, string $selector): string
{
    $node = $browser->getCrawler()->filter($selector);
    b6Require($node->count() > 0, 'CSRF_FORM_MISSING');
    $token = (string) $node->first()->attr('value');
    b6Require($token !== '', 'CSRF_TOKEN_MISSING');
    return $token;
}

function b6Login(string $email, string $password): KernelBrowser
{
    $browser = new KernelBrowser(new Kernel('test', false));
    $browser->request('GET', '/login');
    b6Status($browser, 200, 'LOGIN_FORM');
    $browser->request('POST', '/login', [
        '_username' => $email,
        '_password' => $password,
        '_csrf_token' => b6Token($browser, 'input[name="_csrf_token"]'),
    ]);
    b6Status($browser, 302, 'LOGIN_SUBMIT');
    b6Require(!str_contains((string) $browser->getResponse()->headers->get('Location'), '/login'), 'LOGIN_REJECTED');
    $browser->request('GET', '/dashboard');
    b6Status($browser, 200, 'AUTHENTICATED_DASHBOARD');
    return $browser;
}

/** @return array{Tenant, AcademicGroup, Subject, User, Student} */
function b6Fixture(EntityManagerInterface $em, string $suffix, string $password): array
{
    $tenant = new Tenant('b6-synthetic-' . $suffix, 'B6 Tenant ' . $suffix, 'PRO');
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
    $user = new User($tenant, 'b6-' . $suffix . '@example.test', password_hash($password, PASSWORD_BCRYPT));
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
    $em = b6Manager($kernel);
    $password = bin2hex(random_bytes(24));
    [$tenantA, $groupA, $subjectA, $teacher, $studentA] = b6Fixture($em, 'A', $password);
    [$tenantB, $groupB, $subjectB, $foreignTeacher, $studentB] = b6Fixture($em, 'B', $password);
    $admin = new User($tenantA, 'b6-admin@example.test', password_hash($password, PASSWORD_BCRYPT));
    $admin->activate();
    $admin->confirmPasswordChange();
    $other = new User($tenantA, 'b6-other@example.test', password_hash($password, PASSWORD_BCRYPT));
    $other->activate();
    $other->confirmPasswordChange();
    $adminRole = Role::tenant($tenantA->id(), 'ROLE_ADMIN', 'B6 Admin');
    $otherGroup = new AcademicGroup($tenantA, $groupA->academicYear(), $groupA->academicGrade(), $groupA->schoolShift(), 'B6-OTHER', 'B6 Group Other');
    $otherStudent = new Student($tenantA, 'B6-OTHER', 'StudentOther', 'Synthetic', 'TI', '9910000003', 'student-other@example.test');
    $otherEnrollment = new Enrollment($tenantA, $otherStudent, $otherGroup, new DateTimeImmutable('today'));
    $otherAssignment = new TeachingAssignment($tenantA, $other, $subjectA, $otherGroup);
    $foreignAssignment = new TeachingAssignment($tenantB, $foreignTeacher, $subjectB, $groupB);
    $foreignRole = Role::tenant($tenantB->id(), 'ROLE_TEACHER', 'B6 Teacher');
    foreach ([$admin, $other, $adminRole, $otherGroup, $otherStudent, $otherEnrollment, $otherAssignment, $foreignAssignment, $foreignRole,
        new UserRole($tenantA, $admin, $adminRole), new UserRole($tenantB, $foreignTeacher, $foreignRole)] as $entity) {
        $em->persist($entity);
    }
    $em->flush();
    $teacherId = $teacher->id()->toRfc4122();
    $subjectId = $subjectA->id()->toRfc4122();
    $groupId = $groupA->id()->toRfc4122();
    $foreignId = $foreignAssignment->id()->toRfc4122();
    $otherId = $otherAssignment->id()->toRfc4122();
    $studentForeignId = $studentB->id()->toRfc4122();
    $kernel->shutdown();

    $gates = [];
    $anon = new KernelBrowser(new Kernel('test', false));
    $anon->request('GET', '/gid');
    b6Status($anon, 302, 'ANONYMOUS');
    $gates['ANONYMOUS_BLOCKED'] = str_contains((string) $anon->getResponse()->headers->get('Location'), '/login');

    $adminBrowser = b6Login($admin->email(), $password);
    $gates['ADMIN_REAL_LOGIN'] = true;
    $adminBrowser->request('GET', '/teaching-assignments/new');
    b6Status($adminBrowser, 200, 'ASSIGNMENT_FORM');
    $token = b6Token($adminBrowser, 'form input[name="_token"]');
    $adminBrowser->request('POST', '/teaching-assignments/new', [
        '_token' => $token, 'teacher_id' => $teacherId, 'subject_id' => $subjectId,
        'academic_group_id' => $groupId, 'starts_on' => '', 'ends_on' => '',
    ]);
    b6Status($adminBrowser, 302, 'ASSIGNMENT_CREATION');
    $adminBrowser->request('GET', '/teaching-assignments');
    b6Status($adminBrowser, 200, 'ADMIN_ASSIGNMENT_LIST');
    b6Require(str_contains(b6Html($adminBrowser), $teacher->email()), 'ASSIGNMENT_NOT_RENDERED');
    $gates['ASSIGNMENT_CREATED'] = true;
    $adminBrowser->request('GET', '/teaching-assignments/new');
    $adminBrowser->request('POST', '/teaching-assignments/new', [
        '_token' => b6Token($adminBrowser, 'form input[name="_token"]'),
        'teacher_id' => $teacherId, 'subject_id' => $subjectB->id()->toRfc4122(),
        'academic_group_id' => $groupB->id()->toRfc4122(), 'starts_on' => '', 'ends_on' => '',
    ]);
    b6Status($adminBrowser, 200, 'FOREIGN_ASSIGNMENT_REJECTED');
    $gates['FOREIGN_ASSIGNMENT_REJECTED'] = true;

    $unprivileged = b6Login($other->email(), $password);
    $unprivileged->request('GET', '/gid');
    b6Status($unprivileged, 302, 'UNPRIVILEGED_GID');
    b6Require(str_contains((string) $unprivileged->getResponse()->headers->get('Location'), '/gid/access'), 'DIAGNOSTIC_REDIRECT');
    $unprivileged->request('GET', '/teaching-assignments');
    b6Status($unprivileged, 403, 'UNPRIVILEGED_ASSIGNMENTS');
    $unprivileged->request('GET', '/gid/plans');
    b6Status($unprivileged, 403, 'UNPRIVILEGED_PLANS');
    $gates['UNPRIVILEGED_BLOCKED'] = true;

    $adminBrowser->request('GET', '/iam/users');
    b6Status($adminBrowser, 200, 'IAM_FORM');
    $adminBrowser->request('POST', '/iam/users', [
        '_token' => b6Token($adminBrowser, 'form input[name="_token"]'),
        'action' => 'grant', 'id' => $teacherId, 'role' => 'ROLE_TEACHER',
    ]);
    b6Status($adminBrowser, 302, 'IAM_GRANT');
    $gates['ROLE_GRANTED'] = true;

    $verify = new Kernel('test', false);
    $db = b6Manager($verify);
    $account = $db->find(User::class, Uuid::fromString($teacherId));
    if (!$account instanceof User) {
        throw new RuntimeException('ACCOUNT_NOT_PERSISTED');
    }
    b6Require(in_array('ROLE_TEACHER', $account->getRoles(), true), 'ROLE_NOT_PERSISTED');
    $assignments = $db->getRepository(TeachingAssignment::class)->findBy(['teacher' => $account]);
    b6Require(count($assignments) === 1, 'ASSIGNMENT_COUNT');
    $assignment = $assignments[0];
    b6Require($assignment->academicGroup()->id()->toRfc4122() === $groupId && $assignment->subject()->id()->toRfc4122() === $subjectId, 'ASSIGNMENT_CONTEXT');
    $assignmentId = $assignment->id()->toRfc4122();
    $today = new DateTimeImmutable('today');
    b6Require((new TeacherAssignmentAccessPolicy())->allows(
        $account,
        $assignment->academicGroup(),
        $assignment,
        $today
    ), 'PERSISTED_ASSIGNMENT_POLICY_DENIED');
    $gates['PERSISTED_ASSIGNMENT_POLICY'] = true;
    $persistedStudent = $db->find(Student::class, $studentA->id());
    if (!$persistedStudent instanceof Student) {
        throw new RuntimeException('STUDENT_NOT_PERSISTED');
    }
    $enrollment = $db->getRepository(Enrollment::class)->findOneBy([
        'tenant' => $account->tenant(),
        'academicGroup' => $assignment->academicGroup(),
        'student' => $persistedStudent,
        'status' => Enrollment::STATUS_ACTIVE,
    ]);
    b6Require($enrollment instanceof Enrollment, 'PERSISTED_ACTIVE_ENROLLMENT_MISSING');
    $gates['PERSISTED_ACTIVE_ENROLLMENT'] = true;
    $verify->shutdown();

    $browser = b6Login($teacher->email(), $password);
    $gates['TEACHER_REAL_LOGIN'] = true;
    $browser->request('GET', '/gid');
    b6Status($browser, 200, 'GID_WORKSPACE');
    $html = b6Html($browser);
    foreach (['B6 Institution A', 'B6 Campus A', 'B6 Jornada A', 'Decimo B6', 'B6-A', 'B6 Fisica A', (new DateTimeImmutable())->format('Y')] as $marker) {
        b6Require(str_contains($html, $marker), 'CONTEXT_MISSING=' . $marker);
    }
    $gates['CONTEXT_RENDERED'] = true;
    b6Require(str_contains($html, $studentA->fullName()) && !str_contains($html, $studentB->fullName()) && !str_contains($html, $otherStudent->fullName()), 'STUDENT_ISOLATION');
    $gates['STUDENT_ISOLATION'] = true;
    b6Require($browser->getCrawler()->filter('select#gid-assignment option[value="' . $assignmentId . '"]')->count() === 1, 'OWN_ASSIGNMENT_OPTION_MISSING');
    b6Require($browser->getCrawler()->filter('select#gid-assignment option[value="' . $foreignId . '"]')->count() === 0, 'FOREIGN_ASSIGNMENT_OPTION_VISIBLE');
    b6Require($browser->getCrawler()->filter('select#gid-assignment option[value="' . $otherId . '"]')->count() === 0, 'OTHER_ASSIGNMENT_OPTION_VISIBLE');
    $token = b6Token($browser, 'form[action="/gid"] input[name="_token"]');
    $browser->request('POST', '/gid', ['_token' => $token, 'assignment' => $assignmentId, 'q' => 'StudentA']);
    b6Status($browser, 200, 'OWN_ASSIGNMENT_FILTER');
    b6Require(str_contains(b6Html($browser), $studentA->fullName()), 'FILTERED_STUDENT_MISSING');
    b6Require(!str_contains(b6Html($browser), $studentB->fullName()) && !str_contains(b6Html($browser), $otherStudent->fullName()), 'FILTERED_STUDENT_LEAK');
    $gates['OWN_ASSIGNMENT_FILTER'] = true;
    $browser->request('POST', '/gid', ['_token' => $token, 'assignment' => $assignmentId, 'student' => $studentA->id()->toRfc4122()]);
    b6Status($browser, 200, 'OWN_STUDENT_DETAIL');
    $detail = b6Html($browser);
    b6Require(str_contains($detail, $studentA->fullName()) && str_contains($detail, 'B6 Institution A') && str_contains($detail, 'B6 Campus A'), 'OWN_STUDENT_DETAIL_MISSING_CONTEXT');
    b6Require(!str_contains($detail, $studentB->fullName()) && !str_contains($detail, $otherStudent->fullName()), 'STUDENT_DETAIL_LEAK');
    $gates['OWN_STUDENT_DETAIL'] = true;
    $browser->request('POST', '/gid', ['_token' => 'invalid', 'assignment' => $assignmentId]);
    b6Status($browser, 403, 'INVALID_CSRF');
    $gates['CSRF_BLOCKED'] = true;
    $browser->request('POST', '/gid', ['_token' => $token, 'assignment' => $otherId]);
    b6Status($browser, 404, 'OTHER_TEACHER_ASSIGNMENT');
    $browser->request('POST', '/gid', ['_token' => $token, 'assignment' => $foreignId]);
    b6Status($browser, 404, 'FOREIGN_ASSIGNMENT');
    $browser->request('POST', '/gid', ['_token' => $token, 'assignment' => $assignmentId, 'student' => $studentForeignId]);
    b6Status($browser, 404, 'FOREIGN_STUDENT');
    $browser->request('POST', '/gid', ['_token' => $token, 'assignment' => $assignmentId, 'student' => $otherStudent->id()->toRfc4122()]);
    b6Status($browser, 404, 'OTHER_GROUP_STUDENT');
    $gates['FOREIGN_CONTEXT_BLOCKED'] = true;

    $browser->request('GET', '/teaching-assignments');
    b6Status($browser, 200, 'OWN_ASSIGNMENTS');
    $html = b6Html($browser);
    b6Require(str_contains($html, 'B6 Fisica A') && !str_contains($html, $other->email()) && !str_contains($html, 'B6 Group Other') && !str_contains($html, 'B6 Fisica B') && !str_contains($html, 'Nueva asignación'), 'ASSIGNMENT_LIST_ISOLATION');
    $gates['ASSIGNMENT_LIST_ISOLATION'] = true;
    $browser->request('GET', '/teaching-assignments/new');
    b6Status($browser, 403, 'TEACHER_ADMIN_BLOCK');
    $gates['ADMIN_ACTION_BLOCKED'] = true;

    $browser->request('GET', '/gid/plans/new');
    b6Status($browser, 200, 'PLAN_FORM');
    $planToken = b6Token($browser, 'form input[name="_token"]');
    $browser->request('POST', '/gid/plans/new', [
        '_token' => $planToken, 'assignment_id' => $otherId, 'title' => 'Forbidden plan',
        'objectives' => 'Synthetic objectives', 'activities' => 'Synthetic activities', 'assessment' => 'Synthetic assessment',
    ]);
    b6Status($browser, 404, 'FORGED_PLAN_ASSIGNMENT');
    $browser->request('POST', '/gid/plans/new', [
        '_token' => $planToken, 'assignment_id' => $assignmentId, 'title' => 'B6 Plan Fisica',
        'objectives' => 'Explicar las leyes de Newton', 'activities' => 'Experimento sintetico de fuerzas',
        'assessment' => 'Rubrica sintetica',
    ]);
    b6Status($browser, 302, 'PLAN_CREATED');
    $planUrl = (string) $browser->getResponse()->headers->get('Location');
    b6Require((bool) preg_match('~^/gid/plans/[0-9a-f-]{36}$~', $planUrl), 'PLAN_REDIRECT');
    $planId = basename($planUrl);
    $browser->request('GET', $planUrl);
    b6Status($browser, 200, 'PLAN_REOPENED');
    b6Require(str_contains(b6Html($browser), 'Experimento sintetico de fuerzas'), 'PLAN_CONTENT');
    $weekToken = b6Token($browser, 'form[action="' . $planUrl . '/weeks"] input[name="_token"]');
    $browser->request('POST', $planUrl . '/weeks', [
        '_token' => $weekToken,
        'week_start' => (new DateTimeImmutable('today'))->modify('monday this week')->format('Y-m-d'),
        'progress' => 'B6 avance semanal sintetico', 'adjustments' => 'B6 ajuste sintetico',
    ]);
    b6Status($browser, 302, 'WEEK_CREATED');
    $browser->request('GET', $planUrl);
    b6Status($browser, 200, 'WEEK_REOPENED');
    b6Require(str_contains(b6Html($browser), 'B6 avance semanal sintetico'), 'WEEK_CONTENT');

    $verify = new Kernel('test', false);
    $db = b6Manager($verify);
    $plan = $db->find(GidLessonPlan::class, Uuid::fromString($planId));
    if (!$plan instanceof GidLessonPlan) {
        throw new RuntimeException('PLAN_NOT_PERSISTED');
    }
    b6Require($plan->assignment()->id()->toRfc4122() === $assignmentId && $plan->title() === 'B6 Plan Fisica', 'PLAN_WRONG_CONTEXT');
    b6Require($db->getRepository(GidLessonPlanRevision::class)->count(['plan' => $plan]) === 1, 'PLAN_REVISION_MISSING');
    $gates['PLAN_PERSISTED'] = true;
    $week = $db->getRepository(GidWeeklyFollowUp::class)->findOneBy(['plan' => $plan]);
    if (!$week instanceof GidWeeklyFollowUp) {
        throw new RuntimeException('WEEK_NOT_PERSISTED');
    }
    b6Require($week->progress() === 'B6 avance semanal sintetico', 'WEEK_WRONG_VALUE');
    b6Require($db->getRepository(GidWeeklyFollowUpRevision::class)->count(['followUp' => $week]) === 1, 'WEEK_REVISION_MISSING');
    $gates['WEEK_PERSISTED'] = true;
    $verify->shutdown();

    $foreignBrowser = b6Login($foreignTeacher->email(), $password);
    $foreignBrowser->request('GET', $planUrl);
    b6Status($foreignBrowser, 404, 'FOREIGN_PLAN');
    $gates['PLAN_ISOLATION'] = true;

    $adminBrowser->request('GET', '/teaching-assignments/' . $assignmentId . '/edit');
    b6Status($adminBrowser, 200, 'ASSIGNMENT_EDIT');
    $adminBrowser->request('POST', '/teaching-assignments/' . $assignmentId . '/edit', [
        '_token' => b6Token($adminBrowser, 'form input[name="_token"]'), 'starts_on' => '', 'ends_on' => '',
    ]);
    b6Status($adminBrowser, 302, 'ASSIGNMENT_DEACTIVATED');
    $browser->request('GET', '/gid');
    b6Status($browser, 200, 'GID_AFTER_DEACTIVATION');
    b6Require(!str_contains(b6Html($browser), $studentA->fullName()), 'REVOKED_STUDENT_VISIBLE');
    $browser->request('GET', '/gid/plans/new');
    b6Status($browser, 200, 'NO_PLAN_CONTEXT');
    b6Require(!str_contains(b6Html($browser), $assignmentId), 'REVOKED_ASSIGNMENT_SELECTABLE');
    $browser->request('POST', '/gid/plans/new', [
        '_token' => $planToken, 'assignment_id' => $assignmentId, 'title' => 'Denied',
    ]);
    b6Status($browser, 404, 'REVOKED_ASSIGNMENT_WRITE');
    $browser->request('POST', $planUrl . '/weeks', ['_token' => $weekToken, 'week_start' => (new DateTimeImmutable('today'))->modify('monday this week')->format('Y-m-d'), 'progress' => 'Denied']);
    b6Status($browser, 403, 'REVOKED_WEEK_WRITE');
    $gates['REVOKED_ASSIGNMENT_BLOCKED'] = true;
    $browser->request('GET', $planUrl);
    b6Status($browser, 200, 'OWN_HISTORY_AFTER_DEACTIVATION');
    b6Require(str_contains(b6Html($browser), 'B6 avance semanal sintetico'), 'HISTORY_LOST');
    $gates['HISTORY_PRESERVED'] = true;
    $gates['EPHEMERAL_DATABASE_CONFIRMED'] = true;
    $gates['SYNTHETIC_DATA_ONLY'] = true;
    echo json_encode($gates, JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'B6_PROBE_ERROR=' . $error->getMessage() . PHP_EOL);
    exit(2);
} finally {
    $kernel->shutdown();
}
