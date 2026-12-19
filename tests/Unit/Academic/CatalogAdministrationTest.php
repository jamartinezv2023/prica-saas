<?php

declare(strict_types=1);

namespace App\Tests\Unit\Academic;

use App\Academic\Domain\ValueObject\EducationStage;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\{AcademicGrade, AcademicGroup, SchoolShift, Subject, SubjectArea, TeachingAssignment};
use App\Controller\{AcademicGradeController, CampusController, InstitutionController, SchoolShiftController, SubjectAreaController, SubjectController};
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Campus, Institution, Tenant};
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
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
use Twig\Environment;

final class CatalogAdministrationTest extends TestCase
{
    private Tenant $tenant;
    private Tenant $foreignTenant;
    private Institution $institution;
    private Institution $foreignInstitution;
    private Campus $campus;
    private Campus $foreignCampus;
    private SubjectArea $area;
    private SubjectArea $foreignArea;
    private User $user;
    private Session $session;
    private RequestStack $stack;
    /** @var array<string, array<string, Campus|Institution|AcademicGrade|SchoolShift|Subject|SubjectArea>> */
    private array $entities = [];
    /** @var list<Campus|Institution|AcademicGrade|SchoolShift|Subject|SubjectArea> */
    private array $persisted = [];
    /** @var list<object> */
    private array $removed = [];
    /** @var array<string,int> */
    private array $dependencies = [];
    /** @var array<string,mixed> */
    private array $view = [];
    private int $flushes = 0;

    protected function setUp(): void
    {
        $this->tenant = new Tenant('catalog-synthetic', 'Institution A');
        $this->tenant->activate();
        $this->foreignTenant = new Tenant('catalog-foreign', 'Institution B');
        $this->institution = new Institution($this->tenant, 'School A');
        $this->foreignInstitution = new Institution($this->foreignTenant, 'School B');
        $this->campus = new Campus($this->tenant, $this->institution, 'Campus A');
        $this->foreignCampus = new Campus($this->foreignTenant, $this->foreignInstitution, 'Campus B');
        $this->area = new SubjectArea($this->tenant, 'SCI', 'Science');
        $this->foreignArea = new SubjectArea($this->foreignTenant, 'FOR', 'Foreign');
        foreach ([$this->institution, $this->foreignInstitution, $this->campus, $this->foreignCampus, $this->area, $this->foreignArea] as $entity) {
            $this->remember($entity);
        }
        $this->user = new User($this->tenant, 'catalog-admin@example.test', 'synthetic-hash');
        $this->user->activate();
        $this->session = new Session(new MockArraySessionStorage());
        $this->stack = new RequestStack();
        $this->request([]);
    }

    private function remember(Campus|Institution|AcademicGrade|SchoolShift|Subject|SubjectArea $entity): void
    {
        $this->entities[$entity::class][$entity->id()->toRfc4122()] = $entity;
    }

    private function configure(AbstractController $controller, bool $authenticated = true): void
    {
        $checker = $this->createMock(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(static fn(string $attribute): bool => $authenticated && in_array($attribute, ['IS_AUTHENTICATED_FULLY', 'ROLE_ADMIN'], true));
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($this->user, 'main', ['ROLE_ADMIN']));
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
    private function request(array $form, string $method = 'POST'): Request
    {
        if ($this->stack->getCurrentRequest() !== null) {
            $this->stack->pop();
        }
        $r = Request::create('/synthetic-catalog', $method, $form);
        $r->setSession($this->session);
        $this->stack->push($r);

        return $r;
    }

    /** @return list<Campus|Institution|AcademicGrade|SchoolShift|Subject|SubjectArea> */
    private function scoped(string $class): array
    {
        return array_values(array_filter($this->entities[$class] ?? [], fn(Campus|Institution|AcademicGrade|SchoolShift|Subject|SubjectArea $e): bool => $e->tenant() === $this->tenant));
    }

    private function database(): EntityManagerInterface
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(function (string $class): EntityRepository {
            $repo = $this->createMock(EntityRepository::class);
            $repo->method('find')->willReturnCallback(fn(mixed $id): ?object => $this->entities[$class][(string) $id] ?? null);
            $repo->method('findOneBy')->willReturnCallback(function (array $criteria) use ($class): ?object {
                self::assertSame($this->tenant, $criteria['tenant']);

                return $this->scoped($class)[0] ?? null;
            });
            $repo->method('findBy')->willReturnCallback(function (array $criteria) use ($class): array {
                self::assertSame($this->tenant, $criteria['tenant']);
                if (isset($criteria['institution'])) {
                    self::assertSame($this->institution, $criteria['institution']);
                }

                return $this->scoped($class);
            });
            $repo->method('count')->willReturnCallback(fn(): int => $this->dependencies[$class] ?? 0);

            return $repo;
        });
        $em->method('persist')->willReturnCallback(function (object $e): void {
            if (!$e instanceof Campus && !$e instanceof Institution && !$e instanceof AcademicGrade && !$e instanceof SchoolShift && !$e instanceof Subject && !$e instanceof SubjectArea) {
                throw new \LogicException('Unexpected persisted class');
            }
            self::assertSame($this->tenant, $e->tenant());
            $this->persisted[] = $e;
            $this->remember($e);
        });
        $em->method('remove')->willReturnCallback(function (object $e): void {
            $this->removed[] = $e;
        });
        $em->method('flush')->willReturnCallback(function (): void {
            ++$this->flushes;
        });

        return $em;
    }

    private function persisted(): Campus|Institution|AcademicGrade|SchoolShift|Subject|SubjectArea
    {
        $e = $this->persisted[count($this->persisted) - 1] ?? null;
        self::assertNotNull($e);

        return $e;
    }

    private function assertWrites(int $persisted, int $removed, int $flushes): void
    {
        self::assertCount($persisted, $this->persisted);
        self::assertCount($removed, $this->removed);
        self::assertSame($flushes, $this->flushes);
    }

    /** @param callable(): mixed $operation */
    private function assertDenied(callable $operation): void
    {
        try {
            $operation();
            self::fail('Expected authorization rejection');
        } catch (AccessDeniedException) {
            $this->addToAssertionCount(1);
        }
    }

    /** @param callable(): mixed $operation */
    private function assertNotFound(callable $operation): void
    {
        try {
            $operation();
            self::fail('Expected tenant isolation rejection');
        } catch (NotFoundHttpException $exception) {
            self::assertSame(404, $exception->getStatusCode());
        }
    }

    /**
     * @param array<string,string> $form
     * @param array<string,string> $invalid
     */
    private function exerciseCatalog(
        CampusController|SchoolShiftController|AcademicGradeController|SubjectAreaController|SubjectController $controller,
        string $prefix,
        array $form,
        array $invalid,
        Campus|SchoolShift|AcademicGrade|SubjectArea|Subject $foreign,
        string $dependency,
        string $viewKey,
        string $editKey
    ): Campus|SchoolShift|AcademicGrade|SubjectArea|Subject {
        $this->configure($controller);
        $em = $this->database();
        $this->remember($foreign);
        $form += ['name' => 'Synthetic catalog entry', 'active' => '1'];
        $this->configure($controller, false);
        $this->assertDenied(fn() => $controller->index($em));
        $this->configure($controller);
        $this->assertDenied(fn() => $controller->create($this->request($form + ['_token' => 'invalid']), $em));
        $controller->create($this->request(array_replace($form, $invalid, ['_token' => $prefix . '_create'])), $em);
        self::assertNotEmpty($this->session->getFlashBag()->get('error'));
        $this->assertWrites(0, 0, 0);
        self::assertSame(302, $controller->create($this->request($form + ['_token' => $prefix . '_create']), $em)->getStatusCode());
        $entry = $this->persisted();
        if ($entry instanceof Institution) {
            self::fail('Unexpected institution');
        }
        self::assertSame($foreign::class, $entry::class);
        self::assertTrue($entry->isActive());
        $id = $entry->id()->toRfc4122();
        self::assertSame(200, $controller->index($em)->getStatusCode());
        $rows = $this->view[$viewKey];
        self::assertIsArray($rows);
        self::assertContains($entry, $rows);
        self::assertNotContains($foreign, $rows);
        self::assertSame(200, $controller->edit($id, $em)->getStatusCode());
        self::assertSame($entry, $this->view[$editKey]);
        $this->assertNotFound(fn() => $controller->edit($foreign->id()->toRfc4122(), $em));
        $this->assertNotFound(fn() => $controller->edit('not-a-uuid', $em));
        $this->assertDenied(fn() => $controller->update($id, $this->request($form + ['_token' => 'invalid']), $em));
        $change = array_replace($form, ['name' => 'Updated catalog entry', '_token' => $prefix . '_update_' . $id]);
        unset($change['active']);
        self::assertSame(422, $controller->update($id, $this->request(array_replace($change, $invalid)), $em)->getStatusCode());
        $this->assertWrites(1, 0, 1);
        self::assertSame(302, $controller->update($id, $this->request($change), $em)->getStatusCode());
        self::assertFalse($entry->isActive());
        self::assertSame('Updated catalog entry', $entry->name());
        $this->assertDenied(fn() => $controller->delete($id, $this->request(['_token' => 'invalid']), $em));
        $delete = ['_token' => $prefix . '_delete_' . $id];
        $this->dependencies[$dependency] = 1;
        $controller->delete($id, $this->request($delete), $em);
        $this->assertWrites(1, 0, 2);
        $this->dependencies[$dependency] = 0;
        $controller->delete($id, $this->request($delete), $em);
        $this->assertWrites(1, 1, 3);

        return $entry;
    }

    public function testCampusLifecycleAndDependencyProtection(): void
    {
        $controller = new CampusController();
        $this->configure($controller);
        self::assertSame('campus/form.html.twig', $controller->new($this->database())->getContent());
        $entry = $this->exerciseCatalog($controller, 'campus', ['address' => 'Synthetic address', 'territorial_zone' => Campus::TERRITORIAL_ZONE_RURAL], ['name' => ''], $this->foreignCampus, SchoolShift::class, 'campuses', 'campus');
        self::assertInstanceOf(Campus::class, $entry);
        self::assertSame($this->institution, $entry->institution());
        self::assertSame('Synthetic address', $entry->address());
        self::assertSame(Campus::TERRITORIAL_ZONE_RURAL, $entry->territorialZone());
        self::assertSame(302, $controller->legacy()->getStatusCode());
    }

    public function testShiftLifecycleChecksTimesAndCampus(): void
    {
        $foreign = new SchoolShift($this->foreignTenant, $this->foreignCampus, 'AM', 'Morning');
        $entry = $this->exerciseCatalog(new SchoolShiftController(), 'school_shift', ['campus_id' => $this->campus->id()->toRfc4122(), 'code' => 'QA', 'starts_at' => '07:00', 'ends_at' => '12:00'], ['starts_at' => '25:00'], $foreign, AcademicGroup::class, 'shifts', 'shift');
        self::assertInstanceOf(SchoolShift::class, $entry);
        self::assertSame($this->campus, $entry->campus());
        self::assertSame('07:00', $entry->startsAt()?->format('H:i'));
        self::assertSame('12:00', $entry->endsAt()?->format('H:i'));
    }

    public function testShiftPresetAndInvalidCampusDoNotMixTenants(): void
    {
        $controller = new SchoolShiftController();
        $this->configure($controller);
        $em = $this->database();
        $form = ['_token' => 'school_shift_create', 'preset' => 'MANANA'];
        $controller->create($this->request($form + ['campus_id' => $this->foreignCampus->id()->toRfc4122()]), $em);
        $controller->create($this->request($form + ['campus_id' => 'invalid']), $em);
        $this->campus->deactivate();
        $controller->create($this->request($form + ['campus_id' => $this->campus->id()->toRfc4122()]), $em);
        self::assertCount(3, $this->session->getFlashBag()->get('error'));
        $this->assertWrites(0, 0, 0);
        $this->campus->activate();
        $controller->create($this->request($form + ['campus_id' => $this->campus->id()->toRfc4122()]), $em);
        $entry = $this->persisted();
        self::assertInstanceOf(SchoolShift::class, $entry);
        self::assertSame('MANANA', $entry->code());
        self::assertNull($entry->startsAt());
        self::assertNull($entry->endsAt());
        self::assertFalse($entry->isActive());
        $this->assertWrites(1, 0, 1);
    }

    public function testGradeLifecycleValidatesSortOrderAndStage(): void
    {
        $foreign = new AcademicGrade($this->foreignTenant, '10', 'Grade', EducationStage::MEDIA, 10);
        $entry = $this->exerciseCatalog(new AcademicGradeController(), 'academic_grade', ['code' => '11', 'education_stage' => 'MEDIA', 'sort_order' => '11'], ['sort_order' => '-1'], $foreign, AcademicGroup::class, 'grades', 'grade');
        self::assertInstanceOf(AcademicGrade::class, $entry);
        self::assertSame(EducationStage::MEDIA, $entry->educationStage());
        self::assertSame(11, $entry->sortOrder());
    }

    public function testAreaLifecycleProtectsSubjects(): void
    {
        $entry = $this->exerciseCatalog(new SubjectAreaController(), 'subject_area', ['code' => 'MAT'], ['code' => ''], $this->foreignArea, Subject::class, 'areas', 'area');
        self::assertInstanceOf(SubjectArea::class, $entry);
        self::assertSame('MAT', $entry->code());
    }

    public function testSubjectLifecycleRejectsCrossInstitutionArea(): void
    {
        $foreign = new Subject($this->foreignTenant, $this->foreignArea, 'SCI', 'Science');
        $entry = $this->exerciseCatalog(new SubjectController(), 'subject', ['code' => 'PHY', 'subject_area_id' => $this->area->id()->toRfc4122()], ['subject_area_id' => $this->foreignArea->id()->toRfc4122()], $foreign, TeachingAssignment::class, 'subjects', 'subject');
        self::assertInstanceOf(Subject::class, $entry);
        self::assertSame($this->area, $entry->subjectArea());
    }

    public function testMissingInstitutionBlocksCampusAndAllowsInitialConfiguration(): void
    {
        unset($this->entities[Institution::class][$this->institution->id()->toRfc4122()]);
        $campus = new CampusController();
        $institution = new InstitutionController();
        $this->configure($campus);
        $this->configure($institution);
        $em = $this->database();
        self::assertSame(409, $campus->index($em)->getStatusCode());
        self::assertSame(409, $campus->new($em)->getStatusCode());
        $this->assertNotFound(fn() => $campus->create($this->request(['_token' => 'campus_create', 'name' => 'Premature campus']), $em));
        self::assertSame(302, $institution->show($em)->getStatusCode());
        self::assertSame(302, $institution->delete($this->request(['_token' => 'institution_delete']), $em)->getStatusCode());
        $this->assertWrites(0, 0, 0);
        self::assertSame(302, $institution->edit($this->request(['_token' => 'institution', 'legal_name' => 'First school']), $em)->getStatusCode());
        $entry = $this->persisted();
        self::assertInstanceOf(Institution::class, $entry);
        self::assertSame('First school', $entry->legalName());
        $this->assertWrites(1, 0, 1);
    }

    public function testInstitutionRequiresLegalNameAndProtectsCampuses(): void
    {
        $controller = new InstitutionController();
        $this->configure($controller);
        $em = $this->database();
        self::assertSame('institution/form.html.twig', $controller->edit($this->request([], 'GET'), $em)->getContent());
        $this->assertDenied(fn() => $controller->edit($this->request(['_token' => 'bad', 'legal_name' => 'Synthetic']), $em));
        $form = ['_token' => 'institution', 'legal_name' => 'Renamed school', 'email' => 'CONTACT@EXAMPLE.TEST', 'municipality' => 'Synthetic municipality', 'time_zone' => 'America/Bogota'];
        self::assertSame(422, $controller->edit($this->request(array_replace($form, ['legal_name' => ''])), $em)->getStatusCode());
        self::assertSame(422, $controller->edit($this->request(array_replace($form, ['email' => 'not-an-email'])), $em)->getStatusCode());
        $this->assertWrites(0, 0, 0);
        self::assertSame(302, $controller->edit($this->request($form), $em)->getStatusCode());
        self::assertSame('Renamed school', $this->institution->legalName());
        self::assertSame('contact@example.test', $this->institution->email());
        self::assertSame('institution/show.html.twig', $controller->show($em)->getContent());
        self::assertSame([$this->campus], $this->view['campuses']);
        $this->assertDenied(fn() => $controller->delete($this->request(['_token' => 'bad']), $em));
        $this->dependencies[Campus::class] = 1;
        $controller->delete($this->request(['_token' => 'institution_delete']), $em);
        $this->assertWrites(0, 0, 1);
        $this->dependencies[Campus::class] = 0;
        $controller->delete($this->request(['_token' => 'institution_delete']), $em);
        $this->assertWrites(0, 1, 2);
    }
}
