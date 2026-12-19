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
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\Uuid;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

function b606Require(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function b606Manager(Kernel $kernel): EntityManagerInterface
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

function b606Status(KernelBrowser $browser, int $expected, string $gate): void
{
    $actual = $browser->getResponse()->getStatusCode();
    b606Require($actual === $expected, $gate . '|HTTP=' . $actual);
}

function b606Html(KernelBrowser $browser): string
{
    return (string) $browser->getResponse()->getContent();
}

function b606Token(KernelBrowser $browser, string $selector): string
{
    $node = $browser->getCrawler()->filter($selector);
    b606Require($node->count() > 0, 'CSRF_FORM_MISSING');
    $token = (string) $node->first()->attr('value');
    b606Require($token !== '', 'CSRF_TOKEN_MISSING');
    return $token;
}

function b606Login(string $email, string $password): KernelBrowser
{
    $browser = new KernelBrowser(new Kernel('test', false));
    $browser->request('GET', '/login');
    b606Status($browser, 200, 'LOGIN_FORM');
    $browser->request('POST', '/login', [
        '_username' => $email,
        '_password' => $password,
        '_csrf_token' => b606Token($browser, 'input[name="_csrf_token"]'),
    ]);
    b606Status($browser, 302, 'LOGIN_SUBMIT');
    b606Require(!str_contains((string) $browser->getResponse()->headers->get('Location'), '/login'), 'LOGIN_REJECTED');
    $browser->request('GET', '/dashboard');
    b606Status($browser, 200, 'AUTHENTICATED_DASHBOARD');
    return $browser;
}

/** @return array{Tenant, AcademicGroup, Subject, User, Student} */
function b606Fixture(EntityManagerInterface $em, string $suffix, string $password): array
{
    $tenant = new Tenant('b606-synthetic-' . $suffix, 'B6 Tenant ' . $suffix, 'PRO');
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
    $user = new User($tenant, 'b606-' . $suffix . '@example.test', password_hash($password, PASSWORD_BCRYPT));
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
    $em = b606Manager($kernel);
    $password = bin2hex(random_bytes(24));
    [$tenant, $group, $subject, $teacher, $student] = b606Fixture($em, 'A', $password);
    [$foreignTenant, $foreignGroup, $foreignSubject, $foreignTeacher, $foreignStudent] = b606Fixture($em, 'B', $password);
    $today = new DateTimeImmutable('today');
    $second = new Student($tenant, 'B606-SECOND', 'SecondStudent', 'Synthetic');
    $withdrawn = new Student($tenant, 'B606-WITHDRAWN', 'WithdrawnStudent', 'Synthetic');
    $withdrawnEnrollment = new Enrollment($tenant, $withdrawn, $group, $today);
    $withdrawnEnrollment->withdraw();
    $future = new Student($tenant, 'B606-FUTURE', 'FutureStudent', 'Synthetic');
    $futureEnrollment = new Enrollment($tenant, $future, $group, $today->modify('+1 day'));
    $other = new User($tenant, 'b606-other@example.test', password_hash($password, PASSWORD_BCRYPT));
    $other->activate();
    $other->confirmPasswordChange();
    $noRole = new User($tenant, 'b606-no-role@example.test', password_hash($password, PASSWORD_BCRYPT));
    $noRole->activate();
    $noRole->confirmPasswordChange();
    $role = Role::tenant($tenant->id(), 'ROLE_TEACHER', 'B606 Teacher');
    $foreignRole = Role::tenant($foreignTenant->id(), 'ROLE_TEACHER', 'B606 Foreign teacher');
    $assignment = new TeachingAssignment($tenant, $teacher, $subject, $group);
    $otherAssignment = new TeachingAssignment($tenant, $other, $subject, $group);
    $noRoleAssignment = new TeachingAssignment($tenant, $noRole, $subject, $group);
    $foreignAssignment = new TeachingAssignment($foreignTenant, $foreignTeacher, $foreignSubject, $foreignGroup);
    $period = new AcademicPeriod($tenant, $group->academicYear(), 1, 'B606 Active period', $today->modify('-3 days'), $today->modify('+3 days'));
    $period->activate();
    $closed = new AcademicPeriod($tenant, $group->academicYear(), 2, 'B606 Closed period', $today->modify('-10 days'), $today->modify('-4 days'));
    $closed->close();
    $foreignPeriod = new AcademicPeriod($foreignTenant, $foreignGroup->academicYear(), 1, 'B606 Foreign period', $today->modify('-3 days'), $today->modify('+3 days'));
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
    $privateEntry = new GidPedagogicalEntry($otherAssignment, $ownEnrollment, $period, $other, 'ASSESSMENT', '[Experiencia significativa] B606 OTHER PRIVATE', null);
    $em->persist($privateEntry);
    $em->persist(new GidPedagogicalEntry($assignment, $ownEnrollment, $period, $teacher, 'ASSESSMENT', '[Experiencia significativa] B606 OWN LEGACY', null));
    $em->flush();
    $privateId = $privateEntry->id()->toRfc4122();
    $assignmentId = $assignment->id()->toRfc4122();
    $studentId = $student->id()->toRfc4122();
    $secondId = $second->id()->toRfc4122();
    $periodId = $period->id()->toRfc4122();
    $teacherId = $teacher->id();
    $db = $em->getConnection();
    $foreignRecord = Uuid::v7()->toRfc4122();
    $db->insert('gid_work_records', ['id' => $foreignRecord, 'tenant_id' => $foreignTenant->id()->toRfc4122(), 'author_id' => $foreignTeacher->id()->toRfc4122(), 'assignment_id' => $foreignAssignment->id()->toRfc4122(), 'period_id' => $foreignPeriod->id()->toRfc4122(), 'category' => 'EXPERIENCE', 'scope' => 'group', 'title' => 'B606 FOREIGN WORK', 'description' => 'Synthetic fixture', 'goal' => '', 'details' => '{}', 'created_at' => $today->format('Y-m-d H:i:s')]);
    $tenantId = $tenant->id()->toRfc4122();
    $ownEnrollmentId = $ownEnrollment->id()->toRfc4122();
    $secondEnrollment = $em->getRepository(Enrollment::class)->findOneBy(['student' => $second,'academicGroup' => $group]);
    if (!$secondEnrollment instanceof Enrollment) {
        throw new RuntimeException('SECOND_ENROLLMENT_MISSING');
    }
    $secondEnrollmentId = $secondEnrollment->id()->toRfc4122();
    $kernel->shutdown();
    $gates = [];

    $route = '/gid/module/EXPERIENCE';
    $page = $route . '?assignment=' . $assignmentId;
    $anonymous = new KernelBrowser(new Kernel('test', false));
    $anonymous->request('GET', $route);
    b606Status($anonymous, 302, 'ANONYMOUS');
    $unprivileged = b606Login($noRole->email(), $password);
    $unprivileged->request('GET', $route);
    b606Status($unprivileged, 403, 'NO_ROLE');
    $gates['ROLE_GUARD'] = true;

    $browser = b606Login($teacher->email(), $password);
    $browser->request('GET', $page);
    b606Status($browser, 200, 'FORM');
    $html = b606Html($browser);
    b606Require(str_contains($html, $studentId) && str_contains($html, $secondId) && str_contains($html, 'B606 Active period'), 'CONTEXT_MISSING');
    b606Require(!str_contains($html, $foreignStudent->id()->toRfc4122()) && !str_contains($html, $withdrawn->id()->toRfc4122()) && !str_contains($html, $future->id()->toRfc4122()), 'DENIED_STUDENT_VISIBLE');
    b606Require(str_contains($html, 'B606 OWN LEGACY') && !str_contains($html, 'B606 OTHER PRIVATE') && !str_contains($html, 'B606 FOREIGN WORK'), 'HISTORY_SCOPE');
    b606Require(!str_contains($html, 'B606 Closed period') && !str_contains($html, 'B606 Foreign period'), 'PERIOD_SCOPE');
    $gates['CONTEXT_AND_LEGACY_READ'] = true;
    $token = b606Token($browser, 'form#module-entry input[name="_token"]');
    b606Require($browser->getCrawler()->filter('form#module-entry textarea[name="strategy"]')->count() === 1 && $browser->getCrawler()->filter('form#module-entry input[name="action"]')->count() === 1, 'DISPATCH_FIELD_COLLISION');
    $base = ['_token' => $token,'assignment' => $assignmentId,'action' => 'save','period' => $periodId,
        'scope' => 'selected','students' => [$studentId,$secondId],'title' => 'B606 Experiencia ambiental',
        'content' => "## Contexto\n**Synthetic school experience**\n<img src=x onerror=alert(1)>",'goal' => 'Review evidence and indicators',
        'objective' => 'Understand the school water cycle','result' => '',
        'context' => 'Water consumption at school','justification' => 'Connect physics and environmental education',
        'participants' => 'Teacher and learners','innovation' => 'Inquiry-based learning',
        'indicator' => 'Number of observation activities completed','evaluation' => 'Review reports using a rubric',
        'implementation' => '','evidence' => '','reflection' => '','transfer' => '',
        'experience_status' => 'PLANNED','experience_outcome' => 'PENDING',
        'experience_start' => $today->format('Y-m-d'),'experience_end' => $today->modify('+2 days')->format('Y-m-d'),
        'strategy' => 'Measurements and discussion'];
    foreach ([
        ['_token' => 'invalid'],
        ['assignment' => $otherAssignment->id()->toRfc4122()],
        ['assignment' => $foreignAssignment->id()->toRfc4122()],
        ['students' => [$studentId,$foreignStudent->id()->toRfc4122()]],
        ['students' => [$studentId,$studentId]],
        ['period' => $closed->id()->toRfc4122()],
        ['period' => $foreignPeriod->id()->toRfc4122()],
        ['experience_status' => 'COMPLETED','experience_outcome' => 'ACHIEVED'],
        ['experience_end' => $today->modify('+15 days')->format('Y-m-d')],
        ['scope' => 'group'],
        ['innovation' => ''],
        ['experience_start' => $today->modify('+3 days')->format('Y-m-d')],
        ['experience_outcome' => 'ACHIEVED'],
        ['experience_status' => 'IMPLEMENTING','implementation' => 'Performed activities'],
    ] as $i => $invalid) {
        $browser->request('POST', $route, array_replace($base, $invalid));
        b606Status($browser, $i === 0 ? 403 : ($i <= 4 ? 404 : 422), 'INVALID_' . $i);
    }
    $missingStatus = $base;
    unset($missingStatus['experience_status']);
    $browser->request('POST', $route, $missingStatus);
    b606Status($browser, 422, 'MISSING_STATUS');
    $verify = new Kernel('test', false);
    $em = b606Manager($verify);
    $db = $em->getConnection();
    b606Require((int) $db->fetchOne('SELECT COUNT(*) FROM gid_work_records WHERE author_id=?', [$teacherId->toRfc4122()]) === 0, 'INVALID_WRITE');
    $verify->shutdown();
    $gates['INVALID_CONTEXT_ATOMIC'] = true;

    $browser->request('POST', $route, $base);
    b606Status($browser, 303, 'CREATE');
    $browser->request('GET', $page);
    b606Status($browser, 200, 'REOPEN');
    b606Require(str_contains(b606Html($browser), 'B606 Experiencia ambiental') && str_contains(b606Html($browser), 'Measurements and discussion'), 'EXPERIENCE_NOT_VISIBLE');
    $verify = new Kernel('test', false);
    $em = b606Manager($verify);
    $db = $em->getConnection();
    $row = $db->fetchAssociative('SELECT * FROM gid_work_records WHERE author_id=? AND category=?', [$teacherId->toRfc4122(),'EXPERIENCE']);
    if ($row === false) {
        throw new RuntimeException('EXPERIENCE_MISSING');
    }
    $record = (string) $row['id'];
    $details = json_decode((string) $row['details'], true, 512, JSON_THROW_ON_ERROR);
    b606Require($row['tenant_id'] === $tenantId && $row['assignment_id'] === $assignmentId && $row['period_id'] === $periodId && $row['scope'] === 'selected' && $details['experience_status'] === 'PLANNED', 'PERSISTED_CONTEXT');
    b606Require($details['innovation'] === $base['innovation'] && $details['evidence'] === '' && $details['experience_start'] === $base['experience_start'] && $details['experience_end'] === $base['experience_end'] && $details['action'] === $base['strategy'], 'PERSISTED_CONTENT');
    $participants = $db->fetchFirstColumn('SELECT enrollment_id FROM gid_work_participants WHERE record_id=? ORDER BY enrollment_id', [$record]);
    $expected = [$ownEnrollmentId,$secondEnrollmentId];
    sort($expected);
    b606Require($participants === $expected, 'PERSISTED_PARTICIPANTS');
    $verify->shutdown();
    $gates['EXPERIENCE_AND_PARTICIPANTS_PERSISTED'] = true;
    b606Require($row['description'] === $base['content'] && $details['_content_format'] === 'prica-rich-v1', 'RICH_SOURCE_PERSISTENCE');
    b606Require(str_contains(b606Html($browser), '<strong>Synthetic school experience</strong>') && str_contains(b606Html($browser), '&lt;img src=x onerror=alert(1)&gt;') && !str_contains(b606Html($browser), '<img src=x onerror=alert(1)>'), 'RICH_SAFE_RENDER');
    // KernelBrowser does not execute JavaScript. The unified rich editor creates its
    // toolbar from opted-in textareas on load; do not assert obsolete server buttons.
    $crawler = $browser->getCrawler();
    $entry = $crawler->filter('form#module-entry');
    foreach (['content', 'context', 'objective', 'strategy', 'goal'] as $field) {
        b606Require($entry->filter('textarea[data-prica-rich][name="' . $field . '"]')->count() === 1, 'RICH_FIELD_MISSING|' . $field);
    }
    b606Require($entry->filter('textarea[data-prica-rich]')->count() > 2, 'RICH_FIELDS_MISSING');
    b606Require($crawler->filter('script[src$="/scripts/prica-circuit-r2.js"][defer]')->count() === 1, 'RICH_SCRIPT_MISSING');
    // Scope to the newly persisted record; other editable records may expose their
    // own valid attachment inputs on the same history page.
    $upload = $crawler->filter('article#record-' . $record . ' form[data-exp-upload][method="post"][enctype="multipart/form-data"]');
    b606Require($upload->count() === 1 && $upload->filter('[data-exp-drop] input[type="file"][name="support"][required]')->count() === 1, 'SUPPORT_SELECTOR_MISSING');
    b606Require(b606Token($browser, 'article#record-' . $record . ' form[data-exp-upload] input[name="record"]') === $record, 'SUPPORT_FORM_RECORD_MISMATCH');
    b606Require($crawler->filter('script[src$="/scripts/gid-experience.js"][defer]')->count() === 1, 'SUPPORT_SCRIPT_MISSING');
    $gates['RICH_TEXT_PERSISTENCE_AND_ESCAPE'] = true;

    $browser->request('GET', $page . '&edit=' . $record);
    b606Status($browser, 200, 'SUPPORT_REVISION_FORM');
    $revisionBeforeSupport = b606Token($browser, 'form#module-entry input[name="revision"]');
    $attach = ['_token' => $token,'assignment' => $assignmentId,'record' => $record,'revision' => $revisionBeforeSupport,'action' => 'attach'];
    $tmp = tempnam(sys_get_temp_dir(), 'prica-b606-support-');
    $tmp2 = tempnam(sys_get_temp_dir(), 'prica-b606-support-');
    if ($tmp === false || $tmp2 === false) {
        throw new RuntimeException('SUPPORT_TEMP_FILE');
    }
    $bytes = "Synthetic pedagogical support, no real student data.\n";
    $bytes2 = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aO9sAAAAASUVORK5CYII=', true);
    if ($bytes2 === false) {
        throw new RuntimeException('BINARY_FIXTURE');
    }
    try {
        file_put_contents($tmp, $bytes);
        file_put_contents($tmp2, $bytes2);
        $file = new UploadedFile($tmp, 'rubrica.txt', 'text/plain', UPLOAD_ERR_OK, true);
        $browser->request('POST', $route, $attach);
        b606Status($browser, 422, 'MISSING_SUPPORT');
        $browser->request('POST', $route, array_replace($attach, ['_token' => 'invalid']), ['support' => $file]);
        b606Status($browser, 403, 'SUPPORT_CSRF');
        $browser->request('POST', $route, array_replace($attach, ['record' => $foreignRecord]), ['support' => $file]);
        b606Status($browser, 404, 'SUPPORT_FOREIGN_RECORD');
        $browser->request('POST', $route, $attach, ['support' => new UploadedFile($tmp, 'rubrica.exe', 'application/octet-stream', UPLOAD_ERR_OK, true)]);
        b606Status($browser, 422, 'SUPPORT_EXTENSION_MISMATCH');
        $oversize = tempnam(sys_get_temp_dir(), 'prica-b606-large-');
        if ($oversize === false) {
            throw new RuntimeException('LARGE_FIXTURE');
        }
        try {
            file_put_contents($oversize, str_repeat('X', 5 * 1024 * 1024 + 1));
            $browser->request('POST', $route, $attach, ['support' => new UploadedFile($oversize, 'large.txt', 'text/plain', UPLOAD_ERR_OK, true)]);
            b606Status($browser, 422, 'SUPPORT_SIZE_LIMIT');
        } finally {
            unlink($oversize);
        }
        $browser->request('POST', $route, $attach, ['support' => $file]);
        b606Status($browser, 303, 'ATTACH_SUPPORT');
        $browser->request('POST', $route, array_replace($base, ['action' => 'update','record' => $record,'revision' => $revisionBeforeSupport]));
        b606Status($browser, 409, 'TEXT_REVISION_INVALIDATED_BY_SUPPORT');
        $browser->request('POST', $route, $attach, ['support' => $file]);
        b606Status($browser, 409, 'SUPPORT_STALE_REVISION');
        $browser->request('GET', $page . '&edit=' . $record);
        b606Status($browser, 200, 'SUPPORT_REOPEN');
        $supportRevision = b606Token($browser, 'form#module-entry input[name="revision"]');
        b606Require($supportRevision !== $revisionBeforeSupport && str_contains(b606Html($browser), 'rubrica.txt'), 'SUPPORT_PERSIST_OR_REVISION');
        $attach['revision'] = $supportRevision;
        $browser->request('POST', $route, $attach, ['support' => $file]);
        b606Status($browser, 422, 'SUPPORT_DUPLICATE');
        $browser->request('POST', $route, $attach, ['support' => new UploadedFile($tmp2, 'retirar.png', 'image/png', UPLOAD_ERR_OK, true)]);
        b606Status($browser, 303, 'SECOND_SUPPORT');
        $verify = new Kernel('test', false);
        $db = b606Manager($verify)->getConnection();
        $supportRow = $db->fetchAssociative('SELECT id,sha256,size_bytes,payload FROM gid_work_experience_supports WHERE record_id=? AND original_name=?', [$record,'rubrica.txt']);
        $removedId = $db->fetchOne('SELECT id FROM gid_work_experience_supports WHERE record_id=? AND original_name=?', [$record,'retirar.png']);
        if ($supportRow === false || !is_string($removedId)) {
            throw new RuntimeException('SUPPORT_ROWS_MISSING');
        }
        b606Require($supportRow['sha256'] === hash('sha256', $bytes) && (int) $supportRow['size_bytes'] === strlen($bytes), 'SUPPORT_DATABASE');
        $supportId = (string) $supportRow['id'];
        $verify->shutdown();
        $download = $page . '&record=' . $record . '&download=' . $supportId;
        $browser->request('GET', $download);
        b606Status($browser, 200, 'DOWNLOAD_SUPPORT');
        b606Require(b606Html($browser) === $bytes && str_contains((string) $browser->getResponse()->headers->get('Content-Disposition'), 'attachment') && $browser->getResponse()->headers->get('X-Content-Type-Options') === 'nosniff', 'DOWNLOAD_INTEGRITY_HEADERS');
        $browser->request('GET', $page . '&record=' . $record . '&download=' . $removedId);
        b606Status($browser, 200, 'DOWNLOAD_BINARY');
        b606Require(b606Html($browser) === $bytes2, 'BINARY_ROUND_TRIP');
        $browser->request('GET', $page . '&record=' . $foreignRecord . '&download=' . $supportId);
        b606Status($browser, 404, 'DOWNLOAD_FOREIGN_RECORD');
        $browser->request('GET', $page . '&edit=' . $record);
        b606Status($browser, 200, 'REMOVE_FORM');
        $remove = array_replace($attach, ['revision' => b606Token($browser, 'form#module-entry input[name="revision"]'),'action' => 'remove_support','support_id' => (string) $removedId]);
        $browser->request('POST', $route, $remove);
        b606Status($browser, 303, 'REMOVE_SUPPORT');
        $browser->request('GET', $page . '&record=' . $record . '&download=' . $removedId);
        b606Status($browser, 404, 'REMOVED_DOWNLOAD');
        $verify = new Kernel('test', false);
        $db = b606Manager($verify)->getConnection();
        $audit = $db->fetchAssociative('SELECT payload,removed_at,removed_by,sha256 FROM gid_work_experience_supports WHERE id=?', [$removedId]);
        b606Require($audit !== false && $audit['payload'] === null && $audit['removed_at'] !== null && $audit['removed_by'] === $teacherId->toRfc4122() && $audit['sha256'] === hash('sha256', $bytes2), 'SUPPORT_REMOVAL_AUDIT');
        $verify->shutdown();
    } finally {
        unlink($tmp);
        unlink($tmp2);
    }
    $gates['SUPPORT_UPLOAD_DOWNLOAD_AND_REMOVAL'] = true;


    $edit = $page . '&edit=' . $record;
    $browser->request('GET', $edit);
    b606Status($browser, 200, 'EDIT_FORM');
    $revision = b606Token($browser, 'form#module-entry input[name="revision"]');
    $update = array_replace($base, ['action' => 'update','record' => $record,'revision' => $revision,'experience_status' => 'IMPLEMENTING','implementation' => 'Two observations completed']);
    foreach ([
        ['record' => $foreignRecord],
        ['students' => [$studentId]],
        ['scope' => 'individual','students' => [$studentId]],
        ['experience_status' => 'EVALUATING','experience_outcome' => 'PARTIAL','result' => 'Observed','evidence' => 'Report'],
        ['experience_outcome' => 'ACHIEVED'],
        ['revision' => str_repeat('0', 64)],
        ['implementation' => ''],
    ] as $i => $invalid) {
        $browser->request('POST', $route, array_replace($update, $invalid));
        b606Status($browser, $i === 0 ? 404 : ($i === 5 ? 409 : 422), 'BAD_UPDATE_' . $i);
    }
    $browser->request('POST', $route, $update);
    b606Status($browser, 303, 'IMPLEMENT');
    $browser->request('POST', $route, $update);
    b606Status($browser, 409, 'STALE_REVISION');
    $browser->request('GET', $edit);
    b606Status($browser, 200, 'EDIT_IMPLEMENTATION');
    $revision2 = b606Token($browser, 'form#module-entry input[name="revision"]');
    b606Require($revision !== $revision2, 'REVISION_UNCHANGED');
    $browser->request('POST', $route, array_replace($update, ['revision' => $revision2,'experience_status' => 'PLANNED']));
    b606Status($browser, 422, 'STATE_REGRESSION');
    $evaluate = array_replace($update, ['revision' => $revision2,'experience_status' => 'EVALUATING','experience_outcome' => 'PARTIAL','result' => 'Two observation reports completed','evidence' => 'Report and rubric']);
    $browser->request('POST', $route, array_replace($evaluate, ['evidence' => '']));
    b606Status($browser, 422, 'EVALUATION_WITHOUT_EVIDENCE');
    $browser->request('POST', $route, $evaluate);
    b606Status($browser, 303, 'EVALUATE');
    $browser->request('GET', $edit);
    b606Status($browser, 200, 'EDIT_EVALUATION');
    $revision3 = b606Token($browser, 'form#module-entry input[name="revision"]');
    $systematize = array_replace($evaluate, ['revision' => $revision3,'experience_status' => 'SYSTEMATIZING','reflection' => 'Improve measurement protocol','transfer' => 'Reusable classroom inquiry']);
    $browser->request('POST', $route, array_replace($systematize, ['reflection' => '']));
    b606Status($browser, 422, 'SYSTEMATIZATION_WITHOUT_REFLECTION');
    $browser->request('POST', $route, $systematize);
    b606Status($browser, 303, 'SYSTEMATIZE');
    $gates['TRANSITIONS_AND_CONCURRENCY'] = true;
    $browser->request('GET', $edit);
    b606Status($browser, 200, 'EDIT_SYSTEMATIZATION');
    $revision4 = b606Token($browser, 'form#module-entry input[name="revision"]');
    $completed = array_replace($systematize, ['revision' => $revision4,'experience_status' => 'COMPLETED']);
    $browser->request('POST', $route, array_replace($completed, ['experience_outcome' => 'PENDING']));
    b606Status($browser, 422, 'PENDING_CLOSURE');
    $browser->request('POST', $route, array_replace($completed, ['transfer' => '']));
    b606Status($browser, 422, 'NO_TRANSFER_CLOSURE');
    $browser->request('POST', $route, $completed);
    b606Status($browser, 303, 'CLOSE');
    $browser->request('GET', $page);
    b606Status($browser, 200, 'CLOSED_LIST');
    $html = b606Html($browser);
    b606Require(str_contains($html, 'Consolidada y cerrada') && str_contains($html, 'Parcialmente alcanzado') && str_contains($html, 'Versiones anteriores'), 'CLOSED_HISTORY');
    $browser->request('GET', $edit);
    b606Status($browser, 404, 'CLOSED_EDIT');
    $verify = new Kernel('test', false);
    $em = b606Manager($verify);
    $db = $em->getConnection();
    $row = $db->fetchAssociative('SELECT * FROM gid_work_records WHERE id=?', [$record]);
    if ($row === false) {
        throw new RuntimeException('CLOSED_EXPERIENCE_MISSING');
    }
    $details = json_decode((string) $row['details'], true, 512, JSON_THROW_ON_ERROR);
    b606Require($details['experience_status'] === 'COMPLETED' && $details['experience_outcome'] === 'PARTIAL' && count($details['_history']) === 4, 'FINAL_STATE_OR_HISTORY');
    foreach (['PLANNED','IMPLEMENTING','EVALUATING','SYSTEMATIZING'] as $i => $state) {
        b606Require($details['_history'][$i]['details']['experience_status'] === $state && $details['_history'][$i]['author_id'] === $teacherId->toRfc4122(), 'REVISION_STATE_OR_AUTHOR');
    }
    b606Require($details['reflection'] === $completed['reflection'] && $details['transfer'] === $completed['transfer'] && $db->fetchFirstColumn('SELECT enrollment_id FROM gid_work_participants WHERE record_id=? ORDER BY enrollment_id', [$record]) === $expected, 'CLOSED_RESULT_OR_PARTICIPANTS');
    $ordered = [];
    foreach (['id','title','description','goal','details','scope','created_at','period_id'] as $key) {
        $ordered[$key] = $row[$key] ?? null;
    }
    $closedRevision = hash('sha256', json_encode($ordered, JSON_THROW_ON_ERROR));
    $verify->shutdown();
    $browser->request('POST', $route, array_replace($completed, ['revision' => $closedRevision]));
    b606Status($browser, 422, 'FINAL_WRITE_IMMUTABLE');
    $gates['CLOSED_WITH_HISTORY'] = true;
    $browser->request('POST', $route, array_replace($remove, ['revision' => $closedRevision,'support_id' => $supportId]));
    b606Status($browser, 422, 'CLOSED_SUPPORT_REMOVE');
    $browser->request('POST', $route, array_replace($attach, ['revision' => $closedRevision]));
    b606Status($browser, 422, 'CLOSED_SUPPORT_ATTACH');
    $browser->request('GET', $download);
    b606Status($browser, 200, 'CLOSED_SUPPORT_DOWNLOAD');
    b606Require(b606Html($browser) === $bytes, 'CLOSED_SUPPORT_BYTES');
    $gates['SUPPORT_CLOSURE_IMMUTABLE'] = true;


    foreach ([
        ['scope' => 'individual','students' => [$studentId],'title' => 'B606 Individual'],
        ['scope' => 'group','students' => [],'title' => 'B606 Group'],
    ] as $variation) {
        $browser->request('POST', $route, array_replace($base, $variation));
        b606Status($browser, 303, 'ALTERNATE_SCOPE');
    }
    $verify = new Kernel('test', false);
    $em = b606Manager($verify);
    $db = $em->getConnection();
    $records = $db->fetchAllAssociative('SELECT id,scope FROM gid_work_records WHERE author_id=? ORDER BY scope', [$teacherId->toRfc4122()]);
    b606Require(count($records) === 3, 'SCOPE_COUNT');
    foreach ($records as $work) {
        $count = (int) $db->fetchOne('SELECT COUNT(*) FROM gid_work_participants WHERE record_id=?', [$work['id']]);
        b606Require($count === match ($work['scope']) {
            'individual' => 1,'selected' => 2,'group' => 0,default => -1
        }, 'SCOPE_PARTICIPANTS');
    }
    $gates['INDIVIDUAL_GROUP_SCOPE'] = true;
    $legacy = Uuid::v7()->toRfc4122();
    $db->insert('gid_work_records', ['id' => $legacy,'tenant_id' => $tenantId,'author_id' => $teacherId->toRfc4122(),'assignment_id' => $assignmentId,'period_id' => $periodId,'category' => 'EXPERIENCE','scope' => 'group','title' => 'Legacy experience','description' => 'Original description','goal' => 'Original goal','details' => json_encode(['objective' => 'Legacy objective','context' => 'Legacy context'], JSON_THROW_ON_ERROR),'created_at' => $today->format('Y-m-d H:i:s')]);
    $verify->shutdown();
    $browser->request('GET', $page . '&edit=' . $legacy);
    b606Status($browser, 200, 'LEGACY_EDIT');
    b606Require(str_contains(b606Html($browser), 'Legacy objective'), 'LEGACY_DATA_NOT_VISIBLE');
    $legacyRevision = b606Token($browser, 'form#module-entry input[name="revision"]');
    $browser->request('POST', $route, array_replace($base, ['action' => 'update','record' => $legacy,'revision' => $legacyRevision,'scope' => 'group','students' => []]));
    b606Status($browser, 303, 'LEGACY_UPGRADE');
    $verify = new Kernel('test', false);
    $em = b606Manager($verify);
    $db = $em->getConnection();
    $legacyJson = $db->fetchOne('SELECT details FROM gid_work_records WHERE id=?', [$legacy]);
    $legacyDetails = json_decode((string) $legacyJson, true, 512, JSON_THROW_ON_ERROR);
    b606Require($legacyDetails['experience_status'] === 'PLANNED' && $legacyDetails['_history'][0]['details']['objective'] === 'Legacy objective', 'LEGACY_DATA_LOST');
    $verify->shutdown();
    $gates['LEGACY_RECORD_UPGRADED'] = true;
    $browser->request('GET', $page . '&offline_context=1');
    b606Status($browser, 200, 'OFFLINE_CONTEXT');
    $handshake = json_decode(b606Html($browser), true, 512, JSON_THROW_ON_ERROR);
    b606Require(is_array($handshake) && $handshake['protocol'] === 'prica-experience-outbox-v1' && $handshake['tenant'] === $tenantId && $handshake['author'] === $teacherId->toRfc4122() && $handshake['assignment'] === $assignmentId && is_string($handshake['token']) && $handshake['token'] !== '' && count($handshake) === 5 && str_contains((string) $browser->getResponse()->headers->get('Cache-Control'), 'no-store'), 'OFFLINE_CONTEXT_NO_STORE');
    $offlineToken = (string) $handshake['token'];
    $offlineOp = Uuid::v4()->toRfc4122();
    $offlineCreate = array_replace($base, ['_token' => $offlineToken,'scope' => 'group','students' => [],'title' => 'B606 OFFLINE NEW','_offline_operation' => $offlineOp,'_offline_tenant' => $tenantId,'_offline_author' => $teacherId->toRfc4122()]);
    $browser->request('POST', $route, array_replace($offlineCreate, ['_token' => 'invalid']));
    b606Status($browser, 403, 'OFFLINE_CSRF');
    $browser->request('POST', $route, array_replace($offlineCreate, ['_offline_author' => $other->id()->toRfc4122()]));
    b606Status($browser, 403, 'OFFLINE_WRONG_AUTHOR');
    $browser->request('POST', $route, array_replace($offlineCreate, ['_offline_tenant' => $foreignTenant->id()->toRfc4122()]));
    b606Status($browser, 403, 'OFFLINE_WRONG_TENANT');
    $browser->request('POST', $route, array_replace($offlineCreate, ['title' => '']));
    b606Status($browser, 422, 'OFFLINE_INVALID_BEFORE_COMMIT');
    $browser->request('POST', $route, $offlineCreate);
    b606Status($browser, 200, 'OFFLINE_CREATE');
    $offlineResult = json_decode(b606Html($browser), true, 512, JSON_THROW_ON_ERROR);
    b606Require($offlineResult['state'] === 'APPLIED' && $offlineResult['operation'] === $offlineOp && $offlineResult['replayed'] === false, 'OFFLINE_CREATE_RECEIPT');
    $offlineRecord = (string) $offlineResult['record'];
    $offlineRevision = (string) $offlineResult['revision'];
    $browser->request('POST', $route, $offlineCreate);
    b606Status($browser, 200, 'OFFLINE_REPLAY');
    $replay = json_decode(b606Html($browser), true, 512, JSON_THROW_ON_ERROR);
    b606Require($replay['record'] === $offlineRecord && $replay['revision'] === $offlineRevision && $replay['replayed'] === true, 'OFFLINE_REPLAY_RECEIPT');
    $browser->request('POST', $route, array_replace($offlineCreate, ['title' => 'B606 WRONG REPLAY']));
    b606Status($browser, 409, 'OFFLINE_OPERATION_REUSED');
    $gates['OFFLINE_HANDSHAKE_CREATE_RETRY'] = true;

    $updateOp = Uuid::v4()->toRfc4122();
    $offlineUpdate = array_replace($offlineCreate, ['action' => 'update','record' => $offlineRecord,'revision' => $offlineRevision,'title' => 'B606 OFFLINE UPDATED','_offline_operation' => $updateOp]);
    $browser->request('POST', $route, array_replace($offlineUpdate, ['experience_status' => 'COMPLETED']));
    b606Status($browser, 422, 'OFFLINE_CLOSURE_REQUIRES_ONLINE');
    $browser->request('POST', $route, $offlineUpdate);
    b606Status($browser, 200, 'OFFLINE_UPDATE');
    $updated = json_decode(b606Html($browser), true, 512, JSON_THROW_ON_ERROR);
    $updatedRevision = (string) $updated['revision'];
    b606Require($updatedRevision !== $offlineRevision && $updated['record'] === $offlineRecord, 'OFFLINE_UPDATE_REVISION');
    $staleOp = Uuid::v4()->toRfc4122();
    $browser->request('POST', $route, array_replace($offlineUpdate, ['_offline_operation' => $staleOp,'title' => 'B606 STALE']));
    b606Status($browser, 409, 'OFFLINE_STALE_UPDATE');
    $stale = json_decode(b606Html($browser), true, 512, JSON_THROW_ON_ERROR);
    b606Require($stale['state'] === 'CONFLICT' && $stale['code'] === 'REVISION_CHANGED', 'OFFLINE_STALE_RESPONSE');
    $browser->request('POST', $route, $offlineUpdate);
    b606Status($browser, 200, 'OFFLINE_UPDATE_RETRY');
    $updatedReplay = json_decode(b606Html($browser), true, 512, JSON_THROW_ON_ERROR);
    b606Require($updatedReplay['revision'] === $updatedRevision && $updatedReplay['replayed'] === true, 'OFFLINE_UPDATE_REPLAY');
    $gates['OFFLINE_CONFLICT_AND_UPDATE_RETRY'] = true;

    $offlineAttachmentOp = Uuid::v4()->toRfc4122();
    $offlineAttach = ['_token' => $offlineToken,'assignment' => $assignmentId,'record' => $offlineRecord,'revision' => $updatedRevision,'action' => 'attach','_offline_operation' => $offlineAttachmentOp,'_offline_tenant' => $tenantId,'_offline_author' => $teacherId->toRfc4122()];
    $offlineTmp = tempnam(sys_get_temp_dir(), 'prica-offline-support-');
    if ($offlineTmp === false) {
        throw new RuntimeException('OFFLINE_TEMP');
    }
    try {
        $offlineBytes = "Offline synthetic support.\n";
        file_put_contents($offlineTmp, $offlineBytes);
        $browser->request('POST', $route, $offlineAttach);
        b606Status($browser, 422, 'OFFLINE_MISSING_FILE');
        $file = new UploadedFile($offlineTmp, 'offline.txt', 'text/plain', UPLOAD_ERR_OK, true);
        $browser->request('POST', $route, $offlineAttach, ['support' => $file]);
        b606Status($browser, 200, 'OFFLINE_ATTACH');
        $attachResult = json_decode(b606Html($browser), true, 512, JSON_THROW_ON_ERROR);
        b606Require($attachResult['record'] === $offlineRecord && $attachResult['revision'] !== $updatedRevision, 'OFFLINE_ATTACH_RECEIPT');
        $browser->request('POST', $route, $offlineAttach, ['support' => $file]);
        b606Status($browser, 200, 'OFFLINE_ATTACH_RETRY');
        $attachReplay = json_decode(b606Html($browser), true, 512, JSON_THROW_ON_ERROR);
        b606Require($attachReplay['revision'] === $attachResult['revision'] && $attachReplay['replayed'] === true, 'OFFLINE_ATTACH_REPLAY');
        file_put_contents($offlineTmp, "Changed payload.\n");
        $browser->request('POST', $route, $offlineAttach, ['support' => new UploadedFile($offlineTmp, 'offline.txt', 'text/plain', UPLOAD_ERR_OK, true)]);
        b606Status($browser, 409, 'OFFLINE_ATTACH_CHANGED_BYTES');
        $verify = new Kernel('test', false);
        $db = b606Manager($verify)->getConnection();
        b606Require((int) $db->fetchOne('SELECT COUNT(*) FROM gid_work_experience_offline_receipts WHERE author_id=?', [$teacherId->toRfc4122()]) === 3, 'OFFLINE_RECEIPTS_EXACT_COUNT');
        b606Require((int) $db->fetchOne('SELECT COUNT(*) FROM gid_work_records WHERE title=?', ['B606 OFFLINE UPDATED']) === 1, 'OFFLINE_RECORD_EXACT_COUNT');
        $stored = $db->fetchAssociative('SELECT id,sha256 FROM gid_work_experience_supports WHERE record_id=?', [$offlineRecord]);
        if ($stored === false) {
            throw new RuntimeException('OFFLINE_FILE_MISSING');
        }
        b606Require($stored['sha256'] === hash('sha256', $offlineBytes) && (int) $db->fetchOne('SELECT COUNT(*) FROM gid_work_experience_supports WHERE record_id=?', [$offlineRecord]) === 1, 'OFFLINE_SUPPORT_EXACT_COUNT');
        $offlineSupportId = (string) $stored['id'];
        $verify->shutdown();
        $browser->request('GET', $page . '&record=' . $offlineRecord . '&download=' . $offlineSupportId);
        b606Status($browser, 200, 'OFFLINE_ATTACHMENT_DOWNLOAD');
        b606Require(b606Html($browser) === $offlineBytes, 'OFFLINE_ATTACHMENT_DOWNLOAD_INTEGRITY');
    } finally {
        unlink($offlineTmp);
    }
    $gates['OFFLINE_ATTACHMENT_RECEIPT_ATOMICITY'] = true;


    $browser->request('GET', $route . '?assignment=' . $foreignAssignment->id()->toRfc4122());
    b606Status($browser, 404, 'FOREIGN_READ');
    $browser->request('GET', $page . '&edit=' . $foreignRecord);
    b606Status($browser, 404, 'FOREIGN_EDIT');
    $otherBrowser = b606Login($other->email(), $password);
    $otherPage = $route . '?assignment=' . $otherAssignment->id()->toRfc4122();
    $otherBrowser->request('GET', $otherPage);
    b606Status($otherBrowser, 200, 'OTHER_TEACHER');
    b606Require(!str_contains(b606Html($otherBrowser), 'B606 Experiencia ambiental'), 'OTHER_TEACHER_LEAK');
    $otherBrowser->request('GET', $otherPage . '&edit=' . $record);
    b606Status($otherBrowser, 404, 'OTHER_TEACHER_EDIT');
    $gates['FOREIGN_ACCESS_BLOCKED'] = true;
    $otherBrowser->request('GET', $otherPage . '&record=' . $record . '&download=' . $supportId);
    b606Status($otherBrowser, 404, 'OTHER_TEACHER_DOWNLOAD');
    $otherBrowser->request('GET', $otherPage);
    b606Status($otherBrowser, 200, 'OTHER_TEACHER_FORM');
    $otherBrowser->request('POST', $route, array_replace($remove, ['_token' => b606Token($otherBrowser, 'form#module-entry input[name="_token"]'),'assignment' => $otherAssignment->id()->toRfc4122(),'support_id' => $supportId]));
    b606Status($otherBrowser, 404, 'OTHER_TEACHER_REMOVE');
    $gates['SUPPORT_CONTEXT_ISOLATED'] = true;
    $otherBrowser->request('GET', $page . '&offline_context=1');
    b606Status($otherBrowser, 404, 'OFFLINE_OTHER_HANDSHAKE');
    $otherBrowser->request('GET', $otherPage . '&offline_context=1');
    b606Status($otherBrowser, 200, 'OFFLINE_OTHER_OWN_HANDSHAKE');
    $otherHandshake = json_decode(b606Html($otherBrowser), true, 512, JSON_THROW_ON_ERROR);
    $otherBrowser->request('POST', $route, array_replace($offlineCreate, ['_token' => (string) $otherHandshake['token'],'assignment' => $otherAssignment->id()->toRfc4122()]));
    b606Status($otherBrowser, 403, 'OFFLINE_OTHER_REPLAY');
    $gates['OFFLINE_SESSION_ISOLATION'] = true;


    $verify = new Kernel('test', false);
    $em = b606Manager($verify);
    $revoked = $em->find(TeachingAssignment::class, Uuid::fromString($assignmentId));
    if (!$revoked instanceof TeachingAssignment) {
        throw new RuntimeException('ASSIGNMENT_MISSING');
    }
    $revoked->deactivate();
    $em->flush();
    $verify->shutdown();
    $browser->request('GET', $page);
    b606Status($browser, 404, 'REVOKED_READ');
    $browser->request('POST', $route, $base);
    b606Status($browser, 404, 'REVOKED_WRITE');
    $browser->request('GET', $download);
    b606Status($browser, 404, 'REVOKED_SUPPORT_DOWNLOAD');
    $browser->request('GET', $page . '&offline_context=1');
    b606Status($browser, 404, 'OFFLINE_REVOKED_CONTEXT');
    $browser->request('POST', $route, $offlineCreate);
    b606Status($browser, 404, 'OFFLINE_REVOKED_REPLAY');
    $gates['REVOKED_ASSIGNMENT_BLOCKED'] = true;
    echo json_encode($gates, JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'B606_PROBE_ERROR=' . $error->getMessage() . PHP_EOL);
    exit(2);
} finally {
    $kernel->shutdown();
}
