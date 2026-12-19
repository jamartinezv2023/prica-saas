<?php

declare(strict_types=1);

namespace App\Tests\Unit\Tracking;

use App\Academic\Application\Security\TeacherAssignmentAccessPolicy;
use App\Academic\Domain\ValueObject\EducationStage;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\{AcademicGrade, AcademicGroup, AcademicYear, Enrollment, SchoolShift, Student, Subject, SubjectArea, TeachingAssignment};
use App\Controller\InclusionController;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\{Role, User, UserRole};
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Campus, Institution, Tenant};
use App\Tracking\Application\Command\{RegisterTrackingRecord, RegisterTrackingRecordHandler};
use App\Tracking\Application\Query\StudentTrackingHistory;
use App\Tracking\Domain\ValueObject\TrackingCategory;
use App\Tracking\Infrastructure\Persistence\InMemory\InMemoryTrackingRecordRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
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

final class InclusionControllerLifecycleTest extends TestCase
{
    private Tenant $tenant;
    private User $teacher;
    private AcademicGroup $group;
    private AcademicGroup $otherGroup;
    private Student $student;
    private Student $otherStudent;
    private TeachingAssignment $assignment;
    private Enrollment $enrollment;
    private Enrollment $otherEnrollment;
    private InMemoryTrackingRecordRepository $records;
    private Session $session;
    /** @var array<string,mixed> */
    private array $view = [];

    protected function setUp(): void
    {
        $today = new \DateTimeImmutable('today');
        $yearNumber = (int) $today->format('Y');
        $this->tenant = new Tenant('piar-synthetic', 'School');
        $this->tenant->activate();
        $campus = new Campus($this->tenant, new Institution($this->tenant, 'School'), 'Campus');
        $year = new AcademicYear($this->tenant, $yearNumber, $today->setDate($yearNumber, 1, 1), $today->setDate($yearNumber, 12, 31));
        $year->activate();
        $grade = new AcademicGrade($this->tenant, '10', 'Grade', EducationStage::MEDIA, 10);
        $shift = new SchoolShift($this->tenant, $campus, 'AM', 'Morning');
        $this->group = new AcademicGroup($this->tenant, $year, $grade, $shift, '10-1', 'Assigned group');
        $this->otherGroup = new AcademicGroup($this->tenant, $year, $grade, $shift, '10-2', 'Unassigned group');
        $subject = new Subject($this->tenant, new SubjectArea($this->tenant, 'SCI', 'Science'), 'PHY', 'Physics');
        $this->teacher = new User($this->tenant, 'piar@example.test', 'synthetic-hash');
        $this->teacher->activate();
        new UserRole($this->tenant, $this->teacher, Role::tenant($this->tenant->id(), 'ROLE_TEACHER', 'Teacher'));
        new UserRole($this->tenant, $this->teacher, Role::tenant($this->tenant->id(), 'ROLE_PEDAGOGICAL_HISTORY_READER', 'Reader'));
        $this->assignment = new TeachingAssignment($this->tenant, $this->teacher, $subject, $this->group);
        $this->student = new Student($this->tenant, 'QA-PIAR1', 'Synthetic', 'Student');
        $this->otherStudent = new Student($this->tenant, 'QA-PIAR2', 'Other', 'Student');
        $this->enrollment = new Enrollment($this->tenant, $this->student, $this->group, $today);
        $this->otherEnrollment = new Enrollment($this->tenant, $this->otherStudent, $this->otherGroup, $today);
        $this->records = new InMemoryTrackingRecordRepository();
        $this->session = new Session(new MockArraySessionStorage());
    }

    private function database(): EntityManagerInterface
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(function (string $class): EntityRepository {
            $repo = $this->createMock(EntityRepository::class);
            $repo->method('findBy')->willReturnCallback(function (array $criteria) use ($class): array {
                self::assertSame($this->tenant, $criteria['tenant']);
                if ($class === TeachingAssignment::class) {
                    self::assertSame($this->teacher, $criteria['teacher']);
                    self::assertTrue($criteria['active']);

                    return [$this->assignment];
                }
                if ($class === AcademicGroup::class) {
                    return [$this->group, $this->otherGroup];
                }
                if ($class === Enrollment::class) {
                    self::assertSame($this->group, $criteria['academicGroup']);
                    self::assertSame(Enrollment::STATUS_ACTIVE, $criteria['status']);

                    return [$this->enrollment, $this->otherEnrollment];
                }
                throw new \LogicException('Unexpected repository');
            });

            return $repo;
        });

        return $em;
    }

    /** @param array<string,string> $params */
    private function call(array $params = [], string $method = 'GET', ?User $user = null): Response
    {
        $user ??= $this->teacher;
        $request = Request::create('/inclusion/piar', $method, $params);
        $request->setSession($this->session);
        $stack = new RequestStack();
        $stack->push($request);
        $checker = $this->createMock(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->with('IS_AUTHENTICATED_FULLY')->willReturn(true);
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
        $csrf = $this->createMock(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturnCallback(static fn(CsrfToken $token): bool => $token->getValue() === $token->getId());
        $router = $this->createMock(RouterInterface::class);
        $router->method('generate')->willReturnCallback(static fn(string $route, array $parameters): string => '/' . $route . '?' . http_build_query($parameters));
        $twig = $this->createMock(Environment::class);
        $twig->method('render')->willReturnCallback(function (string $template, array $view): string {
            $this->view = $view;

            return $template;
        });
        $container = new ContainerBuilder();
        $container->set('security.authorization_checker', $checker);
        $container->set('security.token_storage', $tokens);
        $container->set('security.csrf.token_manager', $csrf);
        $container->set('router', $router);
        $container->set('request_stack', $stack);
        $container->set('twig', $twig);
        $controller = new InclusionController();
        $controller->setContainer($container);

        return $controller->index($request, $this->database(), new StudentTrackingHistory($this->records), new RegisterTrackingRecordHandler($this->records), new TeacherAssignmentAccessPolicy());
    }

    /** @return array<string,string> */
    private function selection(): array
    {
        return ['group_id' => $this->group->id()->toRfc4122(), 'student_id' => $this->student->id()->toRfc4122()];
    }

    /** @return array<string,string> */
    private function form(): array
    {
        return $this->selection() + ['_token' => 'piar_register_' . $this->student->id()->toRfc4122(), 'title' => 'Synthetic PIAR', 'barrier' => 'Access barrier', 'adjustment' => 'Accessible resources', 'responsible' => 'Teacher', 'valid_until' => '2026-12-31', 'strengths' => 'Visual learning', 'learning_objectives' => 'Practice with accessible materials'];
    }

    /** @return list<\App\Tracking\Domain\Model\TrackingRecord> */
    private function history(): array
    {
        return $this->records->findStudentHistory($this->tenant->id()->toRfc4122(), $this->student->id()->toRfc4122());
    }

    public function testReadRequiresExplicitPedagogicalRole(): void
    {
        $ordinaryTeacher = new User($this->tenant, 'ordinary@example.test', 'synthetic-hash');
        new UserRole($this->tenant, $ordinaryTeacher, Role::tenant($this->tenant->id(), 'ROLE_TEACHER', 'Teacher'));
        $this->expectException(AccessDeniedException::class);
        $this->call([], 'GET', $ordinaryTeacher);
    }

    public function testReadLimitsGroupsStudentsAndHistoryToAuthorizedContext(): void
    {
        self::assertSame(200, $this->call()->getStatusCode());
        self::assertNull($this->view['selectedGroupId']);
        self::assertSame([], $this->view['students']);
        $handler = new RegisterTrackingRecordHandler($this->records);
        $today = new \DateTimeImmutable();
        foreach ([$this->group, $this->otherGroup] as $group) {
            $handler(new RegisterTrackingRecord(Uuid::v4()->toRfc4122(), $this->tenant->id()->toRfc4122(), $this->student->id()->toRfc4122(), $this->teacher->id()->toRfc4122(), TrackingCategory::INCLUSION_PIAR, $group->name(), 'Synthetic content', $today, $today, $group->id()->toRfc4122()));
        }
        $response = $this->call($this->selection());
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        self::assertSame($this->student->id()->toRfc4122(), $this->view['selectedStudentId']);
        $records = $this->view['records'];
        self::assertIsArray($records);
        self::assertCount(1, $records);
        self::assertIsArray($records[0]);
        self::assertSame('Assigned group', $records[0]['title']);
        $this->expectException(NotFoundHttpException::class);
        $this->call(['group_id' => $this->otherGroup->id()->toRfc4122()]);
    }

    public function testWriteValidatesCsrfRequiredFieldsLengthAndExactStudent(): void
    {
        try {
            $this->call(array_replace($this->form(), ['_token' => 'bad']), 'POST');
            self::fail('Forged CSRF must be rejected');
        } catch (AccessDeniedException) {
            self::assertSame([], $this->history());
        }
        foreach ([['title' => ''], ['valid_until' => '2026-02-31'], ['strengths' => str_repeat('a', 1501)], ['adjustment' => str_repeat('b', 4001)]] as $invalid) {
            self::assertSame(422, $this->call(array_replace($this->form(), $invalid), 'POST')->getStatusCode());
            self::assertNotEmpty($this->session->getFlashBag()->get('error'));
            self::assertSame([], $this->history());
        }
        $this->expectException(NotFoundHttpException::class);
        $this->call(array_replace($this->form(), ['student_id' => $this->otherStudent->id()->toRfc4122()]), 'POST');
    }

    public function testValidWritePreservesExactLongitudinalContextAndOptionalFields(): void
    {
        $response = $this->call($this->form(), 'POST');
        self::assertSame(302, $response->getStatusCode());
        self::assertStringContainsString('student_id=' . $this->student->id()->toRfc4122(), (string) $response->headers->get('Location'));
        $records = $this->history();
        self::assertCount(1, $records);
        self::assertSame(TrackingCategory::INCLUSION_PIAR, $records[0]->category());
        self::assertSame($this->group->id()->toRfc4122(), $records[0]->academicGroupId());
        self::assertSame($this->student->id()->toRfc4122(), $records[0]->studentId());
        self::assertStringContainsString('BARRERA: Access barrier', $records[0]->content());
        self::assertStringContainsString('Visual learning', $records[0]->content());
        self::assertStringContainsString('Practice with accessible materials', $records[0]->content());
        self::assertSame(200, $this->call($this->selection())->getStatusCode());
        self::assertIsArray($records = $this->view['records']);
        self::assertCount(1, $records);
    }
}
