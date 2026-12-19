<?php

declare(strict_types=1);

namespace App\Tests\Unit\Academic;

use App\Academic\Domain\ValueObject\EducationStage;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\{AcademicGrade, AcademicGroup, AcademicYear, Enrollment, SchoolShift, Student};
use App\Controller\{EnrollmentController, StudentController};
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Campus, Institution, Tenant};
use App\Tracking\Application\Query\{PedagogicalHistory, StudentTrackingHistory};
use App\Tracking\Domain\Port\TrackingRecordRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Exception\{BadRequestHttpException, NotFoundHttpException};
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

final class StudentEnrollmentLifecycleTest extends TestCase
{
    private Tenant $tenant;
    private User $user;
    private Student $student;
    private Student $foreign;
    private AcademicGroup $group;
    private AcademicGroup $foreignGroup;
    private Session $session;
    private RequestStack $stack;
    /** @var array<string,array<string,Student|AcademicGroup|Enrollment>> */
    private array $entities = [];
    /** @var list<Student|Enrollment> */
    private array $persisted = [];
    /** @var array<string,mixed> */
    private array $view = [];
    private int $flushes = 0;

    protected function setUp(): void
    {
        $this->tenant = new Tenant('student-synthetic', 'School A');
        $foreign = new Tenant('student-foreign', 'School B');
        $this->user = new User($this->tenant, 'school@example.test', 'synthetic-hash');
        $this->student = new Student($this->tenant, 'DEMO-QA-1', 'Synthetic', 'Student');
        $this->foreign = new Student($foreign, 'DEMO-QA-2', 'Other', 'Student');
        $this->group = $this->groupFor($this->tenant);
        $this->foreignGroup = $this->groupFor($foreign);
        foreach ([$this->student, $this->foreign, $this->group, $this->foreignGroup] as $e) {
            $this->remember($e);
        }
        $this->session = new Session(new MockArraySessionStorage());
        $this->stack = new RequestStack();
    }

    private function groupFor(Tenant $tenant): AcademicGroup
    {
        $year = new AcademicYear($tenant, 2026);
        $year->activate();
        $campus = new Campus($tenant, new Institution($tenant, 'School'), 'Campus');
        $shift = new SchoolShift($tenant, $campus, 'AM', 'Morning');
        $grade = new AcademicGrade($tenant, '10', 'Grade 10', EducationStage::MEDIA, 10);

        return new AcademicGroup($tenant, $year, $grade, $shift, '10-1', 'Group');
    }

    private function remember(Student|AcademicGroup|Enrollment $e): void
    {
        $this->entities[$e::class][$e->id()->toRfc4122()] = $e;
    }

    private function configure(AbstractController $controller, bool $admin = true): void
    {
        $checker = $this->createMock(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(static fn(string $attribute): bool => $attribute === 'IS_AUTHENTICATED_FULLY' || ($admin && $attribute === 'ROLE_ADMIN'));
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($this->user, 'main', ['ROLE_USER']));
        $csrf = $this->createMock(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturnCallback(static fn(CsrfToken $token): bool => $token->getValue() === $token->getId());
        $router = $this->createMock(RouterInterface::class);
        $router->method('generate')->willReturnCallback(static fn(string $route, array $params): string => '/' . $route . '?' . http_build_query($params));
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
        $container->set('request_stack', $this->stack);
        $container->set('twig', $twig);
        $controller->setContainer($container);
    }

    /** @param array<string,string> $form */
    private function request(array $form = [], string $method = 'POST'): Request
    {
        if ($this->stack->getCurrentRequest() !== null) {
            $this->stack->pop();
        }
        $r = Request::create('/synthetic', $method, $form);
        $r->setSession($this->session);
        $this->stack->push($r);

        return $r;
    }

    /** @param array<string,mixed> $criteria
     * @return list<Student|AcademicGroup|Enrollment>
     */
    private function selected(string $class, array $criteria): array
    {
        self::assertSame($this->tenant, $criteria['tenant']);
        $result = [];
        foreach ($this->entities[$class] ?? [] as $e) {
            if ($e->tenant() !== $this->tenant || (isset($criteria['id']) && (string) $criteria['id'] !== $e->id()->toRfc4122())) {
                continue;
            }
            if (($e instanceof Student || $e instanceof AcademicGroup) && isset($criteria['active']) && $e->isActive() !== $criteria['active']) {
                continue;
            }
            if ($e instanceof Enrollment && ((isset($criteria['status']) && $e->status() !== $criteria['status']) || (isset($criteria['student']) && $e->student() !== $criteria['student']) || (isset($criteria['academicGroup']) && $e->academicGroup() !== $criteria['academicGroup']))) {
                continue;
            }
            $result[] = $e;
        }

        return $result;
    }

    private function database(): EntityManagerInterface
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(function (string $class): EntityRepository {
            $repo = $this->createMock(EntityRepository::class);
            $repo->method('findOneBy')->willReturnCallback(fn(array $criteria): ?object => $this->selected($class, $criteria)[0] ?? null);
            $repo->method('findBy')->willReturnCallback(fn(array $criteria): array => $this->selected($class, $criteria));
            $repo->method('count')->willReturnCallback(fn(array $criteria): int => count($this->selected($class, $criteria)));

            return $repo;
        });
        $em->method('persist')->willReturnCallback(function (object $entity): void {
            if (!$entity instanceof Student && !$entity instanceof Enrollment) {
                self::fail('Unexpected persistence type');
            }
            $this->persisted[] = $entity;
            $this->remember($entity);
        });
        $em->method('flush')->willReturnCallback(function (): void {
            ++$this->flushes;
        });
        $em->expects(self::never())->method('remove');

        return $em;
    }

    private function assertWrites(int $inserts, int $flushes): void
    {
        self::assertCount($inserts, $this->persisted);
        self::assertSame($flushes, $this->flushes);
    }

    /** @param callable(): mixed $operation */
    private function assertDenied(callable $operation): void
    {
        try {
            $operation();
            self::fail('Expected access denial');
        } catch (AccessDeniedException) {
            $this->addToAssertionCount(1);
        }
    }

    public function testStudentProfileAndLifecycleRetainEnrollmentHistory(): void
    {
        $repo = $this->createMock(TrackingRecordRepository::class);
        $repo->expects(self::exactly(2))->method('findStudentHistory')->with($this->tenant->id()->toRfc4122(), $this->student->id()->toRfc4122())->willReturn([]);
        $history = new StudentTrackingHistory($repo);
        $controller = new StudentController(new PedagogicalHistory($history), $history);
        $em = $this->database();
        $this->configure($controller, false);
        $this->assertDenied(fn() => $controller->create($this->request([], 'GET'), $em));
        $this->configure($controller);
        self::assertSame(200, $controller->index($this->request(['active' => '1'], 'GET'), $em)->getStatusCode());
        self::assertSame([$this->student], $this->view['students']);
        $this->assertDenied(fn() => $controller->create($this->request(['_token' => 'bad']), $em));
        $form = ['_token' => 'student_create', 'institutional_code' => 'DEMO-QA-NEW', 'first_names' => 'New', 'last_names' => 'Student', 'document_type' => 'TI', 'document_number' => '100001'];
        self::assertSame(200, $controller->create($this->request(array_replace($form, ['document_type' => 'INVALID'])), $em)->getStatusCode());
        $this->assertWrites(0, 0);
        self::assertSame(302, $controller->create($this->request($form), $em)->getStatusCode());
        $this->assertWrites(1, 1);
        $new = $this->persisted[0];
        self::assertInstanceOf(Student::class, $new);
        self::assertSame('DEMO-QA-NEW', $new->institutionalCode());
        self::assertSame('TI', $new->documentType());
        $id = $this->student->id()->toRfc4122();
        self::assertSame(200, $controller->show($id, $em)->getStatusCode());
        self::assertSame([], $this->view['pedagogicalHistory']);
        try {
            $controller->show($this->foreign->id()->toRfc4122(), $em);
            self::fail('Other tenant is not authorized');
        } catch (NotFoundHttpException $e) {
            self::assertSame(404, $e->getStatusCode());
        }
        self::assertSame(200, $controller->edit($id, $this->request([], 'GET'), $em)->getStatusCode());
        $controller->edit($id, $this->request(['_token' => 'student_edit_' . $id, 'first_names' => 'Updated', 'last_names' => 'Student']), $em);
        self::assertSame('Updated', $this->student->firstNames());
        self::assertNull($this->student->documentType());
        $enrollment = new Enrollment($this->tenant, $this->student, $this->group);
        $this->remember($enrollment);
        $status = ['_token' => 'student_status_' . $id, 'action' => 'deactivate'];
        $controller->status($id, $this->request($status), $em);
        self::assertTrue($this->student->isActive());
        $this->assertWrites(1, 2);
        $enrollment->withdraw();
        $controller->status($id, $this->request($status), $em);
        self::assertFalse($this->student->isActive());
        self::assertSame(Enrollment::STATUS_WITHDRAWN, $enrollment->status());
        $controller->status($id, $this->request(array_replace($status, ['action' => 'activate'])), $em);
        self::assertTrue($this->student->isActive());
        $this->assertWrites(1, 4);
        $this->expectException(BadRequestHttpException::class);
        $controller->status($id, $this->request(array_replace($status, ['action' => 'invalid'])), $em);
    }

    public function testEnrollmentRejectsForeignAndInactiveContextAndPreservesWithdrawal(): void
    {
        $controller = new EnrollmentController();
        $this->configure($controller);
        $em = $this->database();
        self::assertSame(200, $controller->create($this->request([], 'GET'), $em)->getStatusCode());
        self::assertSame([$this->student], $this->view['students']);
        $form = ['_token' => 'enrollment_create', 'student_id' => $this->student->id()->toRfc4122(), 'academic_group_id' => $this->group->id()->toRfc4122(), 'enrolled_on' => '2026-12-18'];
        $this->assertDenied(fn() => $controller->create($this->request(array_replace($form, ['_token' => 'bad'])), $em));
        foreach ([['student_id' => $this->foreign->id()->toRfc4122()], ['academic_group_id' => $this->foreignGroup->id()->toRfc4122()], ['student_id' => 'invalid']] as $invalid) {
            self::assertSame(200, $controller->create($this->request(array_replace($form, $invalid)), $em)->getStatusCode());
        }
        $this->student->deactivate();
        self::assertSame(200, $controller->create($this->request($form), $em)->getStatusCode());
        $this->assertWrites(0, 0);
        $this->student->activate();
        self::assertSame(302, $controller->create($this->request($form), $em)->getStatusCode());
        $entry = $this->persisted[0];
        self::assertInstanceOf(Enrollment::class, $entry);
        self::assertSame($this->student, $entry->student());
        self::assertSame($this->group, $entry->academicGroup());
        self::assertSame('2026-12-18', $entry->enrolledOn()->format('Y-m-d'));
        $id = $entry->id()->toRfc4122();
        $status = ['_token' => 'enrollment_status_' . $id, 'action' => 'withdraw'];
        $controller->status($id, $this->request($status), $em);
        self::assertSame(Enrollment::STATUS_WITHDRAWN, $entry->status());
        $this->student->deactivate();
        $controller->status($id, $this->request(array_replace($status, ['action' => 'activate'])), $em);
        self::assertSame(Enrollment::STATUS_WITHDRAWN, $entry->status());
        $this->assertWrites(1, 2);
        $this->student->activate();
        $controller->status($id, $this->request(array_replace($status, ['action' => 'activate'])), $em);
        self::assertSame(Enrollment::STATUS_ACTIVE, $entry->status());
        self::assertSame(200, $controller->index($this->request(['group_id' => $this->group->id()->toRfc4122(), 'status' => Enrollment::STATUS_ACTIVE], 'GET'), $em)->getStatusCode());
        self::assertSame([$entry], $this->view['enrollments']);
        self::assertSame($this->group, $this->view['selectedGroup']);
        $this->assertWrites(1, 3);
    }
}
