<?php

declare(strict_types=1);

namespace App\Tests\Unit\Tracking;

use App\Academic\Application\Security\TeacherAssignmentAccessPolicy;
use App\Academic\Domain\ValueObject\EducationStage;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\{AcademicGrade, AcademicGroup, AcademicPeriod, AcademicYear, Enrollment, SchoolShift, Student, Subject, SubjectArea, TeachingAssignment};
use App\Controller\EnvironmentalManagementController;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\{Evidence, EvidenceAcademicContext};
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\{Role, User, UserRole};
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Campus, Institution, Tenant};
use App\Tracking\Application\Command\RegisterTrackingRecordHandler;
use App\Tracking\Application\Query\{EnvironmentalTrackingCriteria, EnvironmentalTrackingQuery, EnvironmentalTrackingResult, TeacherEnvironmentalContext};
use App\Tracking\Infrastructure\Persistence\InMemory\InMemoryTrackingRecordRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Uid\Uuid;
use Twig\Environment;

final class EnvironmentalManagementControllerTest extends TestCase
{
    /** @return array{User, EntityManagerInterface, array{academic_group_id:string,subject_id:string,student_id:string,evidence_id:string}, \DateTimeImmutable} */
    private function context(): array
    {
        $today = new \DateTimeImmutable('today');
        $yearNumber = (int) $today->format('Y');
        $tenant = new Tenant('env-controller-test', 'Synthetic');
        $tenant->activate();
        $institution = new Institution($tenant, 'School');
        $campus = new Campus($tenant, $institution, 'Campus');
        $year = new AcademicYear($tenant, $yearNumber, $today->setDate($yearNumber, 1, 1), $today->setDate($yearNumber, 12, 31));
        $year->activate();
        $grade = new AcademicGrade($tenant, '10', 'Grade', EducationStage::MEDIA, 10);
        $shift = new SchoolShift($tenant, $campus, 'AM', 'Morning');
        $group = new AcademicGroup($tenant, $year, $grade, $shift, '10-1', 'Group');
        $area = new SubjectArea($tenant, 'SCI', 'Science');
        $subject = new Subject($tenant, $area, 'PHY', 'Physics');
        $teacher = new User($tenant, 'env-controller@example.test', 'synthetic-hash');
        $teacher->activate();
        new UserRole($tenant, $teacher, Role::tenant($tenant->id(), 'ROLE_TEACHER', 'Teacher'));
        $assignment = new TeachingAssignment($tenant, $teacher, $subject, $group);
        $student = new Student($tenant, 'SYN-01', 'Student', 'Demo');
        $enrollment = new Enrollment($tenant, $student, $group, $today);
        $period = new AcademicPeriod($tenant, $year, 1, 'Period', $today->setDate($yearNumber, 1, 1), $today->setDate($yearNumber, 12, 31));
        $evidence = new Evidence($tenant, $teacher, $campus, $period, $area, 'Evidence', null, $today);
        $context = new EvidenceAcademicContext($evidence, $tenant, $group, $subject, $enrollment);
        $assignments = $this->createMock(EntityRepository::class);
        $assignments->method('findBy')->willReturn([$assignment]);
        $enrollments = $this->createMock(EntityRepository::class);
        $enrollments->method('findBy')->willReturn([$enrollment]);
        $evidences = $this->createMock(EntityRepository::class);
        $evidences->method('findBy')->willReturn([$context]);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(static fn(string $class): EntityRepository => match ($class) {
            TeachingAssignment::class => $assignments,
            Enrollment::class => $enrollments,
            EvidenceAcademicContext::class => $evidences,
            default => throw new \RuntimeException('Unexpected repository'),
        });

        return [$teacher, $em, [
            'academic_group_id' => $group->id()->toRfc4122(),
            'subject_id' => $subject->id()->toRfc4122(),
            'student_id' => $student->id()->toRfc4122(),
            'evidence_id' => $evidence->id()->toRfc4122(),
        ], $today];
    }

    private function controller(User $teacher, EnvironmentalTrackingQuery $query, Request $request, Environment $twig): EnvironmentalManagementController
    {
        $checker = $this->createMock(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->with('IS_AUTHENTICATED_FULLY')->willReturn(true);
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($teacher, 'main', $teacher->getRoles()));
        $csrf = $this->createMock(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturnCallback(static fn(CsrfToken $token): bool => $token->getId() === 'environmental_management_create' && $token->getValue() === 'synthetic-token');
        $router = $this->createMock(RouterInterface::class);
        $router->method('generate')->willReturnCallback(static fn(string $route, array $params): string => '/' . $route . '?' . http_build_query($params));
        $request->setSession(new Session(new MockArraySessionStorage()));
        $stack = new RequestStack();
        $stack->push($request);
        $container = new ContainerBuilder();
        $container->set('security.authorization_checker', $checker);
        $container->set('security.token_storage', $tokens);
        $container->set('security.csrf.token_manager', $csrf);
        $container->set('router', $router);
        $container->set('request_stack', $stack);
        $container->set('twig', $twig);
        $controller = new EnvironmentalManagementController($query, new TeacherEnvironmentalContext(new TeacherAssignmentAccessPolicy()));
        $controller->setContainer($container);

        return $controller;
    }

    public function testExactEvidenceAndRecordFilterPreserveScopeAndPrivateResponse(): void
    {
        [$teacher, $em, $ids, $today] = $this->context();
        $record = Uuid::v4()->toRfc4122();
        $tracking = new EnvironmentalTrackingResult($record, $ids['student_id'], $teacher->id()->toRfc4122(), 'Environmental record', 'Content', $today, $today, 'ACTIVE', $ids['academic_group_id'], $ids['subject_id'], $ids['evidence_id']);
        $query = $this->createMock(EnvironmentalTrackingQuery::class);
        $query->expects(self::once())->method('count')->with(self::callback(static function (EnvironmentalTrackingCriteria $criteria) use ($teacher, $ids, $record): bool {
            self::assertSame($teacher->tenantId()->toRfc4122(), $criteria->tenantId);
            self::assertSame($record, $criteria->recordId);
            self::assertSame($ids['evidence_id'], $criteria->evidenceId);
            self::assertSame([$ids['academic_group_id'] => ['subjects' => [$ids['subject_id']], 'students' => [$ids['student_id']]]], $criteria->scope);
            self::assertSame(225, $criteria->offset);
            self::assertSame('00:00:00', $criteria->from?->format('H:i:s'));
            self::assertSame('23:59:59', $criteria->to?->format('H:i:s'));

            return true;
        }))->willReturn(1);
        $query->expects(self::once())->method('search')->with(self::callback(static function (EnvironmentalTrackingCriteria $criteria): bool {
            self::assertSame(0, $criteria->offset);
            self::assertSame(25, $criteria->limit);

            return true;
        }))->willReturn([$tracking]);
        $twig = $this->createMock(Environment::class);
        $twig->expects(self::once())->method('render')
            ->with('environmental_management/index.html.twig', self::callback(static function (array $view) use ($tracking, $record): bool {
                self::assertSame([$tracking], $view['environmental_records']);
                self::assertSame([$record => true], $view['visible_evidence']);
                self::assertSame(1, $view['environmental_page']);
                self::assertSame(1, $view['environmental_last_page']);

                return true;
            }))->willReturn('Environmental history');
        $request = Request::create('/environmental-management?' . http_build_query($ids + [
            'record_id' => $record, 'page' => '10', 'from' => $today->format('Y-m-d'), 'to' => $today->format('Y-m-d'),
        ]));
        $response = $this->controller($teacher, $query, $request, $twig)->index($request, $em);
        self::assertSame(200, $response->getStatusCode());
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        self::assertSame('Environmental history', $response->getContent());
    }

    public function testForgedFilterFailsBeforeHistoryQuery(): void
    {
        [$teacher, $em] = $this->context();
        $query = $this->createMock(EnvironmentalTrackingQuery::class);
        $query->expects(self::never())->method('count');
        $query->expects(self::never())->method('search');
        $twig = $this->createMock(Environment::class);
        $twig->expects(self::never())->method('render');
        $request = Request::create('/environmental-management?student_id=' . Uuid::v4()->toRfc4122());
        $this->expectException(NotFoundHttpException::class);
        $this->controller($teacher, $query, $request, $twig)->index($request, $em);
    }

    public function testValidRegistrationPersistsExactContextAndRedirectsToRecord(): void
    {
        [$teacher, $em, $ids, $today] = $this->context();
        $query = $this->createMock(EnvironmentalTrackingQuery::class);
        $query->expects(self::never())->method('search');
        $twig = $this->createMock(Environment::class);
        $twig->expects(self::never())->method('render');
        $request = Request::create('/environmental-management', 'POST', $ids + [
            '_token' => 'synthetic-token', 'title' => ' Test ', 'content' => ' Content ', 'occurred_at' => $today->format('Y-m-d'),
        ]);
        $repo = new InMemoryTrackingRecordRepository();
        $response = $this->controller($teacher, $query, $request, $twig)->create($request, $em, new RegisterTrackingRecordHandler($repo));
        self::assertSame(302, $response->getStatusCode());
        $records = $repo->findStudentHistory($teacher->tenantId()->toRfc4122(), $ids['student_id']);
        self::assertCount(1, $records);
        $record = $records[0];
        self::assertSame('Test', $record->title());
        self::assertSame('Content', $record->content());
        self::assertSame($ids['academic_group_id'], $record->academicGroupId());
        self::assertSame($ids['subject_id'], $record->subjectId());
        self::assertSame($ids['evidence_id'], $record->evidenceId());
        self::assertStringContainsString('record_id=' . $record->id(), (string) $response->headers->get('Location'));
    }

    public function testInvalidCsrfDoesNotWrite(): void
    {
        [$teacher, $em, $ids, $today] = $this->context();
        $query = $this->createMock(EnvironmentalTrackingQuery::class);
        $twig = $this->createMock(Environment::class);
        $request = Request::create('/environmental-management', 'POST', $ids + [
            '_token' => 'wrong', 'title' => 'Test', 'content' => 'Content', 'occurred_at' => $today->format('Y-m-d'),
        ]);
        $repo = new InMemoryTrackingRecordRepository();
        try {
            $this->controller($teacher, $query, $request, $twig)->create($request, $em, new RegisterTrackingRecordHandler($repo));
            self::fail('Invalid CSRF must throw');
        } catch (AccessDeniedException) {
            self::assertSame([], $repo->findStudentHistory($teacher->tenantId()->toRfc4122(), $ids['student_id']));
        }
    }
}
