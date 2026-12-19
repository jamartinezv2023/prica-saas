<?php

declare(strict_types=1);

namespace App\Tests\Unit\Academic;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\{AcademicGroup, AcademicPeriod, AcademicYear};
use App\Controller\AcademicController;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\Evidence;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\MockObject\MockObject;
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
use Twig\Environment;

final class AcademicCalendarControllerTest extends TestCase
{
    private Tenant $tenant;
    private User $user;
    private Session $session;
    private RequestStack $stack;
    /** @var list<AcademicYear> */
    private array $years = [];
    /** @var list<AcademicPeriod> */
    private array $periods = [];
    private int $groups = 0;
    private int $evidences = 0;
    private int $flushes = 0;

    protected function setUp(): void
    {
        $this->tenant = new Tenant('calendar-test', 'Synthetic');
        $this->tenant->activate();
        $this->user = new User($this->tenant, 'calendar@example.test', 'synthetic-hash');
        $this->user->activate();
        $this->session = new Session(new MockArraySessionStorage());
        $this->stack = new RequestStack();
    }

    private function controller(?Environment $twig = null): AcademicController
    {
        $checker = $this->createMock(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->with('IS_AUTHENTICATED_FULLY')->willReturn(true);
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($this->user, 'main', $this->user->getRoles()));
        $csrf = $this->createMock(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturnCallback(static fn(CsrfToken $token): bool => $token->getValue() === $token->getId());
        $router = $this->createMock(RouterInterface::class);
        $router->method('generate')->willReturnCallback(static fn(string $route, array $params): string => '/' . $route . '?' . http_build_query($params));
        $container = new ContainerBuilder();
        $container->set('security.authorization_checker', $checker);
        $container->set('security.token_storage', $tokens);
        $container->set('security.csrf.token_manager', $csrf);
        $container->set('router', $router);
        $container->set('request_stack', $this->stack);
        $container->set('twig', $twig ?? $this->createMock(Environment::class));
        $controller = new AcademicController();
        $controller->setContainer($container);

        return $controller;
    }

    /** @param array<string, mixed> $params */
    private function request(array $params = [], string $method = 'POST'): Request
    {
        if ($this->stack->getCurrentRequest() !== null) {
            $this->stack->pop();
        }
        $request = Request::create('/academic', $method, $params);
        $request->setSession($this->session);
        $this->stack->push($request);

        return $request;
    }

    /** @param array<string,mixed> $criteria
     * @return list<AcademicYear> */
    private function findYears(array $criteria): array
    {
        self::assertSame($this->tenant, $criteria['tenant']);

        return array_values(array_filter($this->years, static fn(AcademicYear $year): bool =>
            (!isset($criteria['year']) || $year->year() === $criteria['year'])
            && (!isset($criteria['status']) || $year->status() === $criteria['status'])));
    }

    /** @param array<string,mixed> $criteria
     * @return list<AcademicPeriod> */
    private function findPeriods(array $criteria): array
    {
        self::assertSame($this->tenant, $criteria['tenant']);

        return array_values(array_filter($this->periods, static fn(AcademicPeriod $period): bool =>
            (!isset($criteria['academicYear']) || $period->academicYear() === $criteria['academicYear'])
            && (!isset($criteria['number']) || $period->number() === $criteria['number'])
            && (!isset($criteria['status']) || $period->status() === $criteria['status'])));
    }

    private function database(): EntityManagerInterface&MockObject
    {
        $yearRepo = $this->createMock(EntityRepository::class);
        $yearRepo->method('findBy')->willReturnCallback(fn(array $criteria): array => $this->findYears($criteria));
        $yearRepo->method('findOneBy')->willReturnCallback(fn(array $criteria): ?AcademicYear => $this->findYears($criteria)[0] ?? null);
        $periodRepo = $this->createMock(EntityRepository::class);
        $periodRepo->method('findBy')->willReturnCallback(fn(array $criteria): array => $this->findPeriods($criteria));
        $periodRepo->method('findOneBy')->willReturnCallback(fn(array $criteria): ?AcademicPeriod => $this->findPeriods($criteria)[0] ?? null);
        $periodRepo->method('count')->willReturnCallback(fn(array $criteria): int => count($this->findPeriods($criteria)));
        $groupRepo = $this->createMock(EntityRepository::class);
        $groupRepo->method('count')->willReturnCallback(function (array $criteria): int {
            self::assertSame($this->tenant, $criteria['tenant']);

            return $this->groups;
        });
        $evidenceRepo = $this->createMock(EntityRepository::class);
        $evidenceRepo->method('count')->willReturnCallback(function (array $criteria): int {
            self::assertSame($this->tenant, $criteria['tenant']);

            return $this->evidences;
        });
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(static fn(string $class): EntityRepository => match ($class) {
            AcademicYear::class => $yearRepo,
            AcademicPeriod::class => $periodRepo,
            AcademicGroup::class => $groupRepo,
            Evidence::class => $evidenceRepo,
            default => throw new \RuntimeException('Unexpected repository'),
        });
        $em->method('persist')->willReturnCallback(function (object $entity): void {
            if ($entity instanceof AcademicYear) {
                $this->years[] = $entity;
            } elseif ($entity instanceof AcademicPeriod) {
                $this->periods[] = $entity;
            } else {
                self::fail('Unexpected persisted entity');
            }
        });
        $em->method('remove')->willReturnCallback(function (object $entity): void {
            $this->years = array_values(array_filter($this->years, static fn(AcademicYear $year): bool => $year !== $entity));
            $this->periods = array_values(array_filter($this->periods, static fn(AcademicPeriod $period): bool => $period !== $entity));
        });
        $em->method('flush')->willReturnCallback(function (): void {
            ++$this->flushes;
        });

        return $em;
    }

    private function assertSuccess(Response $response): void
    {
        self::assertSame(302, $response->getStatusCode());
        self::assertNotEmpty($this->session->getFlashBag()->get('success'));
        self::assertSame([], $this->session->getFlashBag()->get('error'));
    }

    private function assertRejected(Response $response, int $previousFlushes): void
    {
        self::assertSame(302, $response->getStatusCode());
        self::assertNotEmpty($this->session->getFlashBag()->get('error'));
        self::assertSame($previousFlushes, $this->flushes);
    }

    public function testYearAndPeriodLifecyclePreservesDependencies(): void
    {
        $controller = $this->controller();
        $em = $this->database();
        $year = ['year' => '2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'ACTIVE'];
        $this->assertSuccess($controller->createYear($this->request($year + ['_token' => 'academic_year_create']), $em));
        self::assertCount(1, $this->years);
        self::assertTrue($this->years[0]->isActive());
        $period = ['academic_year' => '2026', 'number' => '1', 'name' => 'First', 'starts_on' => '2026-01-01', 'ends_on' => '2026-06-30', 'status' => 'ACTIVE'];
        $this->assertSuccess($controller->createPeriod($this->request($period + ['_token' => 'academic_period_create']), $em));
        self::assertCount(1, $this->periods);
        self::assertTrue($this->periods[0]->isActive());
        $this->assertRejected($controller->updateYear(2026, $this->request(array_replace($year, ['status' => 'CLOSED', '_token' => 'academic_year_update_2026'])), $em), 2);
        $this->assertRejected($controller->deleteYear(2026, $this->request(['_token' => 'academic_year_delete_2026']), $em), 2);
        $this->assertRejected($controller->updateYear(2026, $this->request(array_replace($year, ['starts_on' => '2026-02-01', '_token' => 'academic_year_update_2026'])), $em), 2);
        $response = $controller->updatePeriod(2026, 1, $this->request(array_replace($period, ['name' => 'Revised', 'status' => 'CLOSED', '_token' => 'academic_period_update_2026_1'])), $em);
        self::assertSame(302, $response->getStatusCode());
        self::assertSame('Revised', $this->periods[0]->name());
        self::assertTrue($this->periods[0]->isClosed());
        $this->assertSuccess($controller->updateYear(2026, $this->request(array_replace($year, ['status' => 'CLOSED', '_token' => 'academic_year_update_2026'])), $em));
        self::assertTrue($this->years[0]->isClosed());
        $this->evidences = 1;
        $this->assertRejected($controller->deletePeriod(2026, 1, $this->request(['_token' => 'academic_period_delete_2026_1']), $em), 4);
        $this->evidences = 0;
        $this->assertSuccess($controller->deletePeriod(2026, 1, $this->request(['_token' => 'academic_period_delete_2026_1']), $em));
        self::assertCount(0, $this->periods);
        $this->groups = 1;
        $this->assertRejected($controller->deleteYear(2026, $this->request(['_token' => 'academic_year_delete_2026']), $em), 5);
        $this->groups = 0;
        $this->assertSuccess($controller->deleteYear(2026, $this->request(['_token' => 'academic_year_delete_2026']), $em));
        self::assertCount(0, $this->years);
        self::assertSame(6, $this->flushes);
    }

    public function testInvalidYearAndConflictingActiveYearAreRejected(): void
    {
        $controller = $this->controller();
        $em = $this->database();
        $this->years[] = new AcademicYear($this->tenant, 2026);
        $this->years[0]->activate();
        foreach ([
            ['year' => 'invalid', 'status' => 'PLANNED'],
            ['year' => '2027', 'status' => 'ACTIVE'],
            ['year' => '2027', 'status' => 'UNKNOWN'],
            ['year' => '2027', 'status' => 'PLANNED', 'starts_on' => '2027-02-30'],
        ] as $params) {
            $this->assertRejected($controller->createYear($this->request($params + ['_token' => 'academic_year_create']), $em), 0);
        }
        self::assertCount(1, $this->years);
        $this->assertSuccess($controller->createYear($this->request(['year' => '2027', 'status' => 'PLANNED', '_token' => 'academic_year_create']), $em));
        self::assertCount(2, $this->years);
        self::assertTrue($this->years[1]->isPlanned());
    }

    public function testPeriodsCannotOverlapOrEscapeAcademicYear(): void
    {
        $controller = $this->controller();
        $em = $this->database();
        $year = new AcademicYear($this->tenant, 2026, new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-12-31'));
        $year->activate();
        $this->years[] = $year;
        $period = new AcademicPeriod($this->tenant, $year, 1, 'First', new \DateTimeImmutable('2026-03-01'), new \DateTimeImmutable('2026-06-30'));
        $period->activate();
        $this->periods[] = $period;
        $base = ['academic_year' => '2026', 'number' => '2', 'name' => 'Second', 'status' => 'PLANNED', '_token' => 'academic_period_create'];
        foreach ([
            ['starts_on' => '2026-06-30', 'ends_on' => '2026-09-01'],
            ['starts_on' => '2025-12-31', 'ends_on' => '2026-02-01'],
            ['starts_on' => '2026-07-01', 'ends_on' => '2027-01-01'],
            ['starts_on' => '', 'ends_on' => '2026-12-31'],
            ['starts_on' => '2026-07-01', 'ends_on' => '2026-12-31', 'status' => 'ACTIVE'],
        ] as $overrides) {
            $this->assertRejected($controller->createPeriod($this->request(array_replace($base, $overrides)), $em), 0);
        }
        $this->assertSuccess($controller->createPeriod($this->request($base + ['starts_on' => '2026-07-01', 'ends_on' => '2026-12-31']), $em));
        self::assertCount(2, $this->periods);
    }

    public function testExplicitYearSelectionAndIndexFallbackAreTenantScoped(): void
    {
        $year = new AcademicYear($this->tenant, 2026);
        $year->activate();
        $this->years[] = $year;
        $twig = $this->createMock(Environment::class);
        $twig->expects(self::exactly(2))->method('render')->with('academic/index.html.twig', self::callback(static function (array $view) use ($year): bool {
            self::assertSame([$year], $view['years']);
            self::assertSame($year, $view['selectedYear']);
            self::assertSame([], $view['periods']);
            self::assertContains('ACTIVE', $view['yearStatuses']);

            return true;
        }))->willReturn('Calendar');
        $controller = $this->controller($twig);
        $em = $this->database();
        $first = $controller->index($this->request(['year' => '2026'], 'GET'), $em);
        $second = $controller->index($this->request(['year' => '9999'], 'GET'), $em);
        self::assertSame(['Calendar', 'Calendar'], [$first->getContent(), $second->getContent()]);
    }

    public function testUnknownYearCannotBeMutated(): void
    {
        $em = $this->database();
        $em->expects(self::never())->method('flush');
        $this->expectException(NotFoundHttpException::class);
        $this->controller()->updateYear(2026, $this->request(['_token' => 'academic_year_update_2026']), $em);
    }

    public function testMissingCsrfRejectsCreationBeforeMutation(): void
    {
        $em = $this->database();
        $em->expects(self::never())->method('persist');
        $this->expectException(AccessDeniedException::class);
        $this->controller()->createYear($this->request(['year' => '2026', '_token' => 'wrong']), $em);
    }
}
