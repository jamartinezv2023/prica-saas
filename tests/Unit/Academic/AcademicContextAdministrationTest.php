<?php

declare(strict_types=1);

namespace App\Tests\Unit\Academic;

use App\Academic\Application\Import\{EnrollmentImportGuard, GroupRosterCsvContract, GroupRosterCsvImporter};
use App\Academic\Domain\ValueObject\EducationStage;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\{AcademicGrade, AcademicGroup, AcademicYear, Enrollment, SchoolShift, Student, Subject, SubjectArea, TeachingAssignment};
use App\Controller\{AcademicGroupController, TeachingAssignmentController};
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\{Role, User, UserRole};
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Campus, Institution, Tenant};
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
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
use Twig\Environment;

final class AcademicContextAdministrationTest extends TestCase
{
    private Tenant $tenant;
    private User $user;
    private AcademicYear $year;
    private AcademicGrade $grade;
    private SchoolShift $shift;
    private AcademicGroup $group;
    private Subject $subject;
    private Session $session;
    private RequestStack $stack;
    private string $root;
    /** @var array<string, array<string, object>> */
    private array $entities = [];
    /** @var list<object> */
    private array $new = [];
    /** @var list<object> */
    private array $removed = [];
    private int $flushes = 0;
    private int $enrollments = 0;
    private int $assignments = 0;

    protected function setUp(): void
    {
        $this->tenant = new Tenant('academic-context-test', 'Synthetic');
        $this->tenant->activate();
        $this->user = new User($this->tenant, 'teacher@example.test', 'synthetic-hash');
        $this->user->activate();
        new UserRole($this->tenant, $this->user, Role::tenant($this->tenant->id(), 'ROLE_TEACHER', 'Teacher'));
        $campus = new Campus($this->tenant, new Institution($this->tenant, 'School'), 'Campus');
        $this->year = new AcademicYear($this->tenant, 2026);
        $this->year->activate();
        $this->grade = new AcademicGrade($this->tenant, '10', 'Grade', EducationStage::MEDIA, 10);
        $this->shift = new SchoolShift($this->tenant, $campus, 'AM', 'Morning');
        $this->group = new AcademicGroup($this->tenant, $this->year, $this->grade, $this->shift, '10-1', 'Group');
        $this->subject = new Subject($this->tenant, new SubjectArea($this->tenant, 'SCI', 'Science'), 'PHY', 'Physics');
        foreach ([$this->user, $this->year, $this->grade, $this->shift, $this->group, $this->subject] as $entity) {
            $this->entities[$entity::class][$entity->id()->toRfc4122()] = $entity;
        }
        $this->session = new Session(new MockArraySessionStorage());
        $this->stack = new RequestStack();
        $this->root = sys_get_temp_dir() . '/prica-academic-context-' . bin2hex(random_bytes(16));
        (new Filesystem())->mkdir($this->root, 0o700);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    private function configure(AbstractController $controller, bool $admin = true): void
    {
        $checker = $this->createMock(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(static fn(string $attribute): bool => $attribute === 'IS_AUTHENTICATED_FULLY' || ($admin && $attribute === 'ROLE_ADMIN'));
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($this->user, 'main', $this->user->getRoles()));
        $csrf = $this->createMock(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturnCallback(static fn(CsrfToken $token): bool => $token->getValue() === $token->getId());
        $router = $this->createMock(RouterInterface::class);
        $router->method('generate')->willReturnCallback(static fn(string $route, array $params): string => '/' . $route . '?' . http_build_query($params));
        $twig = $this->createMock(Environment::class);
        $twig->method('render')->willReturnCallback(static fn(string $template): string => $template);
        $container = new ContainerBuilder();
        $container->set('security.authorization_checker', $checker);
        $container->set('security.token_storage', $tokens);
        $container->set('security.csrf.token_manager', $csrf);
        $container->set('router', $router);
        $container->set('request_stack', $this->stack);
        $container->set('twig', $twig);
        $controller->setContainer($container);
    }

    /** @param array<string,mixed> $params */
    private function request(array $params = [], ?UploadedFile $file = null, string $method = 'POST'): Request
    {
        if ($this->stack->getCurrentRequest() !== null) {
            $this->stack->pop();
        }
        $request = Request::create('/academic', $method, $params, [], $file === null ? [] : ['csv_file' => $file]);
        $request->setSession($this->session);
        $this->stack->push($request);

        return $request;
    }

    private function database(): EntityManagerInterface
    {
        $connection = $this->createMock(Connection::class);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($connection);
        $em->method('getRepository')->willReturnCallback(function (string $class): EntityRepository {
            $repo = $this->createMock(EntityRepository::class);
            $repo->method('find')->willReturnCallback(fn(mixed $id): ?object => $this->entities[$class][(string) $id] ?? null);
            $repo->method('findOneBy')->willReturnCallback(function (array $criteria) use ($class): ?object {
                self::assertSame($this->tenant, $criteria['tenant']);

                return isset($criteria['id']) ? ($this->entities[$class][(string) $criteria['id']] ?? null) : null;
            });
            $repo->method('findBy')->willReturnCallback(fn(): array => array_values($this->entities[$class] ?? []));
            $repo->method('count')->willReturnCallback(fn(): int => match ($class) {
                Enrollment::class => $this->enrollments,
                TeachingAssignment::class => $this->assignments,
                default => 0,
            });

            return $repo;
        });
        $em->method('persist')->willReturnCallback(function (object $entity): void {
            $this->new[] = $entity;
            if ($entity instanceof AcademicGroup || $entity instanceof TeachingAssignment) {
                $this->entities[$entity::class][$entity->id()->toRfc4122()] = $entity;
            }
        });
        $em->method('remove')->willReturnCallback(function (object $entity): void {
            $this->removed[] = $entity;
        });
        $em->method('flush')->willReturnCallback(function (): void {
            ++$this->flushes;
        });

        return $em;
    }

    private function assertPersistedCount(int $count): void
    {
        self::assertCount($count, $this->new);
    }

    private function persistedEntity(int $index): object
    {
        $entity = $this->new[$index] ?? null;
        self::assertNotNull($entity);

        return $entity;
    }

    /** @param list<object> $expected */
    private function assertRemovedEntities(array $expected): void
    {
        self::assertSame($expected, $this->removed);
    }

    /** @return array<string,string> */
    private function groupForm(): array
    {
        return [
            '_token' => 'academic_group_create',
            'academic_year_id' => $this->year->id()->toRfc4122(),
            'academic_grade_id' => $this->grade->id()->toRfc4122(),
            'school_shift_id' => $this->shift->id()->toRfc4122(),
            'code' => '10-2',
            'name' => 'New group',
        ];
    }

    public function testGroupLifecycleRejectsInvalidContextAndProtectsEnrollmentHistory(): void
    {
        $controller = new AcademicGroupController();
        $this->configure($controller);
        $em = $this->database();
        $foreign = new AcademicYear(new Tenant('other-context', 'Other'), 2026);
        $this->entities[AcademicYear::class][$foreign->id()->toRfc4122()] = $foreign;
        foreach (['missing', $foreign->id()->toRfc4122()] as $badYear) {
            $response = $controller->create($this->request(array_replace($this->groupForm(), ['academic_year_id' => $badYear])), $em);
            self::assertSame(302, $response->getStatusCode());
            self::assertNotEmpty($this->session->getFlashBag()->get('error'));
        }
        $this->assertPersistedCount(0);
        $controller->create($this->request($this->groupForm()), $em);
        $group = $this->persistedEntity(0);
        self::assertInstanceOf(AcademicGroup::class, $group);
        self::assertSame('10-2', $group->code());
        $id = $group->id()->toRfc4122();
        $update = array_replace($this->groupForm(), ['_token' => 'academic_group_update_' . $id, 'name' => 'Renamed', 'active' => '0']);
        $controller->update($id, $this->request($update), $em);
        self::assertSame('Renamed', $group->name());
        self::assertFalse($group->isActive());
        $controller->update($id, $this->request(array_replace($update, ['active' => '1'])), $em);
        self::assertTrue($group->isActive());
        $delete = ['_token' => 'academic_group_delete_' . $id];
        $this->enrollments = 1;
        $controller->delete($id, $this->request($delete), $em);
        $this->assertRemovedEntities([]);
        $this->enrollments = 0;
        $this->assignments = 1;
        $controller->delete($id, $this->request($delete), $em);
        $this->assertRemovedEntities([]);
        $this->assignments = 0;
        $controller->delete($id, $this->request($delete), $em);
        $this->assertRemovedEntities([$group]);
        self::assertSame(4, $this->flushes);
    }

    private function csv(string $student): UploadedFile
    {
        $path = $this->root . '/' . bin2hex(random_bytes(8)) . '.csv';
        file_put_contents($path, GroupRosterCsvContract::headerLine() . "\n" . $student . ",TI,1234567890,Test,Student,test@example.test\n");

        return new UploadedFile($path, 'roster.csv', 'text/csv', UPLOAD_ERR_OK, true);
    }

    public function testRosterImportRequiresMatchingPreviewAndExplicitConfirmation(): void
    {
        $controller = new AcademicGroupController();
        $this->configure($controller);
        $em = $this->database();
        $id = $this->group->id()->toRfc4122();
        $importer = new GroupRosterCsvImporter($em);
        $guard = new EnrollmentImportGuard();
        $key = $guard->sessionKey($this->group);
        $token = ['_token' => 'academic_group_import_' . $id];
        $file = $this->csv('SYN-001');
        self::assertSame('academic_group/import.html.twig', $controller->import($id, $this->request([], null, 'GET'), $em, $importer, $guard)->getContent());
        $controller->import($id, $this->request($token), $em, $importer, $guard);
        self::assertNotEmpty($this->session->getFlashBag()->get('error'));
        $controller->import($id, $this->request($token + ['mode' => 'preview'], $file), $em, $importer, $guard);
        self::assertSame($guard->fingerprint($file, $this->tenant, $this->group), $this->session->get($key));
        foreach ([
            [$token + ['mode' => 'confirm'], $file],
            [$token + ['mode' => 'confirm', 'confirmed' => '1'], $this->csv('SYN-002')],
            [$token + ['mode' => 'unexpected'], $file],
        ] as [$params, $upload]) {
            $controller->import($id, $this->request($params, $upload), $em, $importer, $guard);
            self::assertNotEmpty($this->session->getFlashBag()->get('error'));
        }
        $this->assertPersistedCount(0);
        self::assertSame(0, $this->flushes);
        $response = $controller->import($id, $this->request($token + ['mode' => 'confirm', 'confirmed' => '1'], $file), $em, $importer, $guard);
        self::assertSame(302, $response->getStatusCode());
        self::assertStringContainsString($id, (string) $response->headers->get('Location'));
        $this->assertPersistedCount(2);
        self::assertInstanceOf(Student::class, $this->persistedEntity(0));
        $enrollment = $this->persistedEntity(1);
        self::assertInstanceOf(Enrollment::class, $enrollment);
        self::assertSame($this->group, $enrollment->academicGroup());
        self::assertFalse($this->session->has($key));
        self::assertSame(1, $this->flushes);
        $template = $controller->csvTemplate();
        self::assertSame(GroupRosterCsvContract::VERSION, $template->headers->get('X-PRICA-Enrollment-Template-Version'));
        self::assertStringContainsString(GroupRosterCsvContract::headerLine(), (string) $template->getContent());
    }

    public function testTeachingAssignmentLifecycleRejectsInvalidAcademicContext(): void
    {
        $controller = new TeachingAssignmentController();
        $this->configure($controller);
        $em = $this->database();
        $form = ['_token' => 'teaching_assignment_create', 'teacher_id' => $this->user->id()->toRfc4122(), 'subject_id' => $this->subject->id()->toRfc4122(), 'academic_group_id' => $this->group->id()->toRfc4122(), 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31'];
        self::assertSame('teaching_assignment/form.html.twig', $controller->create($this->request([], null, 'GET'), $em)->getContent());
        foreach ([
            ['teacher_id' => 'bad'],
            ['subject_id' => 'bad'],
            ['academic_group_id' => 'bad'],
            ['starts_on' => '2026-02-30'],
            ['ends_on' => '2025-01-01'],
        ] as $invalid) {
            self::assertSame(200, $controller->create($this->request(array_replace($form, $invalid)), $em)->getStatusCode());
            self::assertNotEmpty($this->session->getFlashBag()->get('error'));
        }
        $this->assertPersistedCount(0);
        self::assertSame(302, $controller->create($this->request($form), $em)->getStatusCode());
        $assignment = $this->persistedEntity(0);
        self::assertInstanceOf(TeachingAssignment::class, $assignment);
        $id = $assignment->id()->toRfc4122();
        self::assertSame('teaching_assignment/form.html.twig', $controller->edit($id, $this->request([], null, 'GET'), $em)->getContent());
        $edit = ['_token' => 'teaching_assignment_edit_' . $id, 'starts_on' => '2026-02-01', 'ends_on' => '2026-11-30'];
        self::assertSame(200, $controller->edit($id, $this->request(array_replace($edit, ['starts_on' => 'invalid'])), $em)->getStatusCode());
        self::assertSame(302, $controller->edit($id, $this->request($edit), $em)->getStatusCode());
        self::assertFalse($assignment->isActive());
        $status = ['_token' => 'teaching_assignment_status_' . $id];
        self::assertSame(400, $controller->status($id, $this->request($status + ['action' => 'unknown']), $em)->getStatusCode());
        $controller->status($id, $this->request($status + ['action' => 'activate']), $em);
        self::assertTrue($assignment->isActive());
        $controller->status($id, $this->request($status + ['action' => 'deactivate']), $em);
        self::assertFalse($assignment->isActive());
        self::assertSame(4, $this->flushes);
        $this->assertRemovedEntities([]);
    }

    public function testUnknownGroupIsNotAccessible(): void
    {
        $controller = new AcademicGroupController();
        $this->configure($controller);
        $this->expectException(NotFoundHttpException::class);
        $controller->delete('missing', $this->request(), $this->database());
    }

    public function testGroupCreationRequiresAdministrator(): void
    {
        $controller = new AcademicGroupController();
        $this->configure($controller, false);
        $this->expectException(AccessDeniedException::class);
        $controller->create($this->request($this->groupForm()), $this->database());
    }
}
