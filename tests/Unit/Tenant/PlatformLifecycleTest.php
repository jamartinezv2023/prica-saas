<?php

declare(strict_types=1);

namespace App\Tests\Unit\Tenant;

use App\Controller\PlatformController;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Institution, Tenant, TenantBranding};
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
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

final class PlatformLifecycleTest extends TestCase
{
    private PlatformController $controller;
    private Tenant $tenant;
    private Institution $institution;
    private User $user;
    private ?TenantBranding $branding = null;
    private Session $session;
    private RequestStack $stack;
    /** @var list<object> */
    private array $persisted = [];
    /** @var array<string,mixed> */
    private array $view = [];
    private int $flushes = 0;

    protected function setUp(): void
    {
        $this->controller = new PlatformController();
        $this->tenant = new Tenant('existing-synthetic', 'Existing School');
        $this->tenant->activate();
        $this->institution = new Institution($this->tenant, 'Existing institution');
        $this->user = new User($this->tenant, 'user@example.test', 'synthetic-hash');
        $this->session = new Session(new MockArraySessionStorage());
        $this->stack = new RequestStack();
        $this->configure(true);
    }

    private function configure(bool $superAdmin): void
    {
        $checker = $this->createMock(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(static fn(string $attribute): bool => $superAdmin && $attribute === 'ROLE_SUPER_ADMIN');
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
        $container->set('security.csrf.token_manager', $csrf);
        $container->set('router', $router);
        $container->set('request_stack', $this->stack);
        $container->set('twig', $twig);
        $this->controller->setContainer($container);
    }

    /** @param array<string,string> $form */
    private function request(array $form = [], string $method = 'POST'): Request
    {
        if ($this->stack->getCurrentRequest() !== null) {
            $this->stack->pop();
        }
        $r = Request::create('/platform', $method, $form);
        $r->setSession($this->session);
        $this->stack->push($r);

        return $r;
    }

    private function database(): EntityManagerInterface
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(function (string $class): EntityRepository {
            $repo = $this->createMock(EntityRepository::class);
            $all = match ($class) {
                Tenant::class => [$this->tenant],
                Institution::class => [$this->institution],
                User::class => [$this->user],
                default => [],
            };
            $repo->method('find')->willReturnCallback(function (mixed $id) use ($all): ?object {
                foreach ($all as $entity) {
                    if ((string) $entity->id() === (string) $id) {
                        return $entity;
                    }
                }

                return null;
            });
            $repo->method('findAll')->willReturn($all);
            $repo->method('findBy')->willReturnCallback(function (array $criteria) use ($all, $class): array {
                if ($class !== Tenant::class) {
                    self::assertSame($this->tenant, $criteria['tenant']);
                }

                return $all;
            });
            $repo->method('findOneBy')->willReturnCallback(function (array $criteria) use ($class): ?object {
                if ($class === TenantBranding::class) {
                    self::assertSame($this->tenant, $criteria['tenant']);

                    return $this->branding;
                }

                return $class === Tenant::class && ($criteria['slug'] ?? null) === $this->tenant->slug() ? $this->tenant : null;
            });

            return $repo;
        });
        $em->method('persist')->willReturnCallback(function (object $entity): void {
            $this->persisted[] = $entity;
            if ($entity instanceof TenantBranding) {
                $this->branding = $entity;
            }
        });
        $em->method('flush')->willReturnCallback(function (): void {
            ++$this->flushes;
        });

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

    /** @param callable(): mixed $operation */
    private function assertInvalid(callable $operation): void
    {
        try {
            $operation();
            self::fail('Expected validation error');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
    }

    public function testPlatformInventoryAndTenantProvisioningRequireSuperAdmin(): void
    {
        $em = $this->database();
        $this->configure(false);
        $this->assertDenied(fn() => $this->controller->index($em));
        $this->assertDenied(fn() => $this->controller->create($this->request(['_token' => 'platform_tenant_new', 'slug' => 'synthetic-qa', 'name' => 'Synthetic school']), $em));
        $this->configure(true);
        self::assertSame('platform/index.html.twig', $this->controller->index($em)->getContent());
        self::assertSame([$this->tenant], $this->view['tenants']);
        self::assertSame([$this->tenant->id()->toRfc4122() => 1], $this->view['institution_counts']);
        self::assertSame([$this->tenant->id()->toRfc4122() => 1], $this->view['user_counts']);
        self::assertSame(['TRIAL' => 0, 'ACTIVE' => 1, 'SUSPENDED' => 0, 'CANCELLED' => 0], $this->view['status_counts']);
        self::assertSame('platform/new.html.twig', $this->controller->create($this->request([], 'GET'), $em)->getContent());
        $form = ['_token' => 'platform_tenant_new', 'slug' => ' SYNTHETIC-QA ', 'name' => 'Synthetic school', 'plan_code' => 'premium'];
        $this->assertDenied(fn() => $this->controller->create($this->request(array_replace($form, ['_token' => 'bad'])), $em));
        foreach (['invalid slug', 'existing-synthetic'] as $slug) {
            self::assertSame(200, $this->controller->create($this->request(array_replace($form, ['slug' => $slug])), $em)->getStatusCode());
        }
        self::assertCount(2, $this->session->getFlashBag()->get('danger'));
        $this->assertWrites(0, 0);
        self::assertSame(302, $this->controller->create($this->request($form), $em)->getStatusCode());
        $this->assertWrites(2, 1);
        $tenant = $this->persisted[0];
        $branding = $this->persisted[1];
        self::assertInstanceOf(Tenant::class, $tenant);
        self::assertInstanceOf(TenantBranding::class, $branding);
        self::assertSame('synthetic-qa', $tenant->slug());
        self::assertSame('PREMIUM', $tenant->planCode());
        self::assertSame($tenant, $branding->tenant());
    }

    public function testTenantLifecycleAndBrandingRejectInvalidStateAndExternalAssets(): void
    {
        $em = $this->database();
        $id = $this->tenant->id()->toRfc4122();
        self::assertSame('platform/show.html.twig', $this->controller->show($id, $em)->getContent());
        self::assertSame([$this->institution], $this->view['institutions']);
        $this->assertDenied(fn() => $this->controller->profile($id, $this->request(['_token' => 'bad']), $em));
        $this->controller->profile($id, $this->request(['_token' => 'profile_' . $id, 'name' => 'Updated School', 'plan_code' => 'premium']), $em);
        self::assertSame('Updated School', $this->tenant->name());
        self::assertSame('PREMIUM', $this->tenant->planCode());
        foreach (['SUSPENDED', 'ACTIVE', 'CANCELLED'] as $status) {
            $this->controller->status($id, $this->request(['_token' => 'status_' . $id, 'status' => $status]), $em);
            self::assertSame($status, $this->tenant->status());
        }
        $this->assertInvalid(fn() => $this->controller->status($id, $this->request(['_token' => 'status_' . $id, 'status' => 'UNKNOWN']), $em));
        $this->assertWrites(0, 4);
        $form = ['_token' => 'branding_' . $id, 'short_name' => 'QA', 'from_name' => 'School QA', 'logo' => 'images/logo.png', 'favicon' => '', 'primary' => '#112233', 'secondary' => '#445566', 'accent' => '#778899'];
        $this->controller->branding($id, $this->request($form), $em);
        $branding = $this->persisted[0];
        self::assertInstanceOf(TenantBranding::class, $branding);
        self::assertSame('/images/logo.png', $branding->logoPath());
        self::assertNull($branding->faviconPath());
        self::assertSame('#112233', $branding->primaryColor());
        self::assertSame('QA', $branding->institutionShortName());
        foreach (['https://example.test/logo.png', '../outside.png', 'javascript:alert(1)'] as $logo) {
            $this->assertInvalid(fn() => $this->controller->branding($id, $this->request(array_replace($form, ['logo' => $logo])), $em));
            self::assertSame('/images/logo.png', $branding->logoPath());
        }
        $this->assertWrites(1, 5);
    }

    public function testInstitutionRegistryLifecycleAndShortSearch(): void
    {
        $em = $this->database();
        $id = $this->tenant->id()->toRfc4122();
        $this->controller->institution($id, $this->request(['_token' => 'institution_' . $id, 'legal_name' => 'New institution', 'municipality' => 'Synthetic town']), $em);
        $new = $this->persisted[0];
        self::assertInstanceOf(Institution::class, $new);
        self::assertSame('New institution', $new->legalName());
        self::assertSame($this->tenant, $new->tenant());
        $institutionId = $this->institution->id()->toRfc4122();
        self::assertSame('platform/institution/show.html.twig', $this->controller->institutionShow($institutionId, $em)->getContent());
        $this->controller->institutionProfile($institutionId, $this->request(['_token' => 'platform_institution_profile_' . $institutionId, 'legal_name' => 'Updated institution', 'email' => 'CONTACT@example.test', 'municipality' => 'Synthetic town']), $em);
        self::assertSame('Updated institution', $this->institution->legalName());
        self::assertSame('contact@example.test', $this->institution->email());
        foreach (['VERIFIED', 'REVIEW_REQUIRED', 'UNVERIFIED'] as $status) {
            $this->controller->institutionRegistryStatus($institutionId, $this->request(['_token' => 'platform_institution_registry_status_' . $institutionId, 'registry_status' => $status]), $em);
            self::assertSame($status, $this->institution->registryStatus());
        }
        $this->assertInvalid(fn() => $this->controller->institutionRegistryStatus($institutionId, $this->request(['_token' => 'platform_institution_registry_status_' . $institutionId, 'registry_status' => 'INVALID']), $em));
        self::assertSame('{"results":[]}', $this->controller->tenantSearch($this->request(['q' => 'A'], 'GET'), $em)->getContent());
        self::assertSame('{"results":[]}', $this->controller->institutionSearch($this->request(['q' => '%_'], 'GET'), $em)->getContent());
        $this->assertWrites(1, 5);
        $this->expectException(NotFoundHttpException::class);
        $this->controller->institutionShow('invalid', $em);
    }
}
