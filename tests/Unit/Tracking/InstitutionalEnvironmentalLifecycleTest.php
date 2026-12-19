<?php

declare(strict_types=1);

namespace App\Tests\Unit\Tracking;

use App\Controller\InstitutionalEnvironmentalController;
use App\Evidence\Application\Service\EvidenceSupportStorage;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Campus, Institution, Tenant};
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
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

final class InstitutionalEnvironmentalLifecycleTest extends TestCase
{
    private Tenant $tenant;
    private Campus $campus;
    private User $actor;
    private InstitutionalEnvironmentalController $controller;
    private EvidenceSupportStorage $storage;
    private string $root;
    /** @var array<string,mixed> */
    private array $view = [];
    /** @var array<string,list<array<string,mixed>>> */
    private array $inserted = [];
    /** @var list<string> */
    private array $events = [];
    private bool $hasCampus = true;

    protected function setUp(): void
    {
        $this->tenant = new Tenant('environment-synthetic', 'Synthetic school');
        $this->campus = new Campus($this->tenant, new Institution($this->tenant, 'Synthetic institution'), 'Campus');
        $this->actor = new User($this->tenant, 'administrator@example.test', 'synthetic-hash');
        $this->root = sys_get_temp_dir() . '/prica-environment-' . bin2hex(random_bytes(12));
        self::assertTrue(mkdir($this->root, 0o700));
        $this->storage = new EvidenceSupportStorage($this->root, 1024, 4096, ['text/plain' => ['txt']], []);
        $this->configure(true);
    }

    protected function tearDown(): void
    {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $entry) {
            self::assertInstanceOf(\SplFileInfo::class, $entry);
            if ($entry->isDir()) {
                rmdir($entry->getPathname());
            } else {
                unlink($entry->getPathname());
            }
        }
        rmdir($this->root);
    }

    private function configure(bool $admin): void
    {
        $checker = $this->createMock(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(static fn(string $attribute): bool => $attribute === 'IS_AUTHENTICATED_FULLY' || ($admin && $attribute === 'ROLE_ADMIN'));
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($this->actor, 'main', ['ROLE_USER']));
        $csrf = $this->createMock(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturnCallback(static fn(CsrfToken $token): bool => $token->getId() === $token->getValue());
        $router = $this->createMock(RouterInterface::class);
        $router->method('generate')->willReturn('/institutional-environment');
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
        $container->set('twig', $twig);
        $this->controller = new InstitutionalEnvironmentalController();
        $this->controller->setContainer($container);
    }

    private function database(bool $fail = false): EntityManagerInterface
    {
        $database = $this->createMock(Connection::class);
        $database->method('beginTransaction')->willReturnCallback(function (): void {
            $this->events[] = 'begin';
        });
        $database->method('commit')->willReturnCallback(function (): void {
            $this->events[] = 'commit';
        });
        $database->method('rollBack')->willReturnCallback(function (): void {
            $this->events[] = 'rollback';
        });
        $database->method('isTransactionActive')->willReturn(true);
        $database->method('insert')->willReturnCallback(function (string $table, array $data) use ($fail): int {
            if ($fail && $table === 'env_institutional_events') {
                throw new \RuntimeException('Synthetic event failure');
            }
            $this->inserted[$table][] = $data;

            return 1;
        });
        $database->method('fetchOne')->willReturnCallback(function (string $sql, array $params): int {
            self::assertStringContainsString('tenant_id = ?', $sql);
            self::assertSame((string) $this->tenant->id(), $params[0]);

            return 41;
        });
        $database->method('fetchAllAssociative')->willReturnCallback(function (string $sql, array $params): array {
            if (str_contains($sql, 'FROM env_institutional_files')) {
                self::assertSame($this->inserted['env_institutional_records'][0]['id'], $params[0]);

                return $this->inserted['env_institutional_files'] ?? [];
            }
            self::assertStringContainsString('tenant_id = ?', $sql);
            self::assertSame((string) $this->tenant->id(), $params[0]);
            if (str_contains($sql, 'LIMIT 20')) {
                self::assertStringContainsString('OFFSET 40', $sql);
                self::assertSame([(string) $this->tenant->id(), (string) $this->campus->id(), 'prae', '2026-12-18'], $params);

                return $this->inserted['env_institutional_records'] ?? [];
            }

            return [['label' => 'prae', 'total' => 1]];
        });
        $database->method('fetchAssociative')->willReturnCallback(function (string $sql, array $params): array|false {
            self::assertSame((string) $this->tenant->id(), $params[1]);
            self::assertStringContainsString('tenant_id=?', $sql);
            $table = str_contains($sql, 'JOIN env_institutional_records') ? 'env_institutional_files' : 'env_institutional_records';
            foreach ($this->inserted[$table] ?? [] as $row) {
                if ($row['id'] === $params[0]) {
                    return $row;
                }
            }

            return false;
        });
        $repo = $this->createMock(EntityRepository::class);
        $repo->method('findBy')->with(['tenant' => $this->tenant])->willReturnCallback(fn(): array => $this->hasCampus ? [$this->campus] : []);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->with(Campus::class)->willReturn($repo);
        $em->method('getConnection')->willReturn($database);

        return $em;
    }

    /** @return array<string,string> */
    private function form(): array
    {
        return ['_token' => 'env_create', 'campus_id' => (string) $this->campus->id(), 'kind' => 'prae', 'title' => '  Synthetic environment  ', 'description' => 'Synthetic inspection', 'process_name' => 'Water management', 'action_plan' => 'Measure water consumption', 'responsible' => 'Synthetic administrator', 'observed_on' => '2026-12-18', 'due_on' => '', 'magnitude' => '2', 'frequency' => '3', 'extent' => '4', 'sensitivity' => '5'];
    }

    private function file(): UploadedFile
    {
        $path = $this->root . '/support.txt';
        file_put_contents($path, 'Synthetic environmental support');

        return new UploadedFile($path, 'support.txt', 'text/plain', null, true);
    }

    /** @param callable(): mixed $call */
    private function assertDenied(callable $call): void
    {
        try {
            $call();
            self::fail('Expected contextual access denial');
        } catch (AccessDeniedException) {
            $this->addToAssertionCount(1);
        }
    }

    /** @param callable(): mixed $call */
    private function assertNotFound(callable $call): void
    {
        try {
            $call();
            self::fail('Expected record not found');
        } catch (NotFoundHttpException) {
            $this->addToAssertionCount(1);
        }
    }

    public function testAdminCreatesAuditedRecordAndSupportAndReadsExactFileWithVerifiedChecksum(): void
    {
        $em = $this->database();
        $response = $this->controller->create(Request::create('/institutional-environment', 'POST', $this->form(), [], ['supports' => [$this->file()]]), $em, $this->storage);
        self::assertSame(303, $response->getStatusCode());
        self::assertSame(['begin', 'commit'], $this->events);
        $record = $this->inserted['env_institutional_records'][0];
        $file = $this->inserted['env_institutional_files'][0];
        $event = $this->inserted['env_institutional_events'][0];
        self::assertSame((string) $this->tenant->id(), $record['tenant_id']);
        self::assertSame((string) $this->campus->id(), $record['campus_id']);
        self::assertSame((string) $this->actor->id(), $record['author_id']);
        self::assertSame('Synthetic environment', $record['title']);
        self::assertSame(120, $record['score']);
        self::assertNull($record['due_on']);
        self::assertSame($record['id'], $event['record_id']);
        self::assertSame('CREATED', $event['event_name']);
        self::assertSame($record['id'], $file['record_id']);
        self::assertSame(hash('sha256', 'Synthetic environmental support'), $file['checksum']);
        self::assertIsString($file['storage_key']);
        self::assertIsString($record['id']);
        self::assertIsString($file['id']);
        $path = $this->storage->absolutePath($file['storage_key']);
        self::assertSame('Synthetic environmental support', file_get_contents($path));
        self::assertSame(200, $this->controller->index(Request::create('/institutional-environment', 'GET', ['campus_id' => (string) $this->campus->id(), 'kind' => 'prae', 'observed_on' => '2026-12-18', 'page' => '999']), $em)->getStatusCode());
        self::assertSame(3, $this->view['page']);
        self::assertSame(3, $this->view['pages']);
        self::assertCount(4, $this->view['charts']);
        self::assertSame(200, $this->controller->files($record['id'], $em)->getStatusCode());
        self::assertSame([$file], $this->view['files']);
        $download = $this->controller->download($file['id'], $em, $this->storage);
        self::assertSame(200, $download->getStatusCode());
        self::assertSame('nosniff', $download->headers->get('X-Content-Type-Options'));
        self::assertTrue($download->headers->hasCacheControlDirective('no-store'));
        file_put_contents($path, 'Tampered synthetic bytes');
        self::assertSame(409, $this->controller->download($file['id'], $em, $this->storage)->getStatusCode());
        $this->assertNotFound(fn() => $this->controller->files((string) Uuid::v7(), $em));
        $this->assertNotFound(fn() => $this->controller->download((string) Uuid::v7(), $em, $this->storage));
    }

    public function testForgedScopeMissingCampusCsrfAndInvalidInputCannotWrite(): void
    {
        $em = $this->database();
        $this->configure(false);
        $this->assertDenied(fn() => $this->controller->index(Request::create('/institutional-environment'), $em));
        $this->configure(true);
        $this->hasCampus = false;
        $this->assertDenied(fn() => $this->controller->index(Request::create('/institutional-environment'), $em));
        $this->hasCampus = true;
        $this->assertDenied(fn() => $this->controller->index(Request::create('/institutional-environment', 'GET', ['campus_id' => (string) Uuid::v7()]), $em));
        $this->assertNotFound(fn() => $this->controller->index(Request::create('/institutional-environment', 'GET', ['kind' => 'invalid']), $em));
        $this->assertDenied(fn() => $this->controller->create(Request::create('/institutional-environment', 'POST', array_replace($this->form(), ['_token' => 'bad'])), $em, $this->storage));
        foreach ([['campus_id' => (string) Uuid::v7()], ['kind' => 'invalid'], ['title' => ' '], ['observed_on' => '2026-02-31'], ['magnitude' => '6']] as $invalid) {
            self::assertSame(422, $this->controller->create(Request::create('/institutional-environment', 'POST', array_replace($this->form(), $invalid)), $em, $this->storage)->getStatusCode());
        }
        self::assertSame([], $this->events);
        self::assertSame([], $this->inserted);
    }

    public function testFailedAuditWriteRollsBackAndRemovesStoredSupport(): void
    {
        $em = $this->database(true);
        try {
            $this->controller->create(Request::create('/institutional-environment', 'POST', $this->form(), [], ['supports' => [$this->file()]]), $em, $this->storage);
            self::fail('Expected transactional exception');
        } catch (\RuntimeException $e) {
            self::assertSame('Synthetic event failure', $e->getMessage());
        }
        self::assertSame(['begin', 'rollback'], $this->events);
        $key = $this->inserted['env_institutional_files'][0]['storage_key'];
        self::assertIsString($key);
        $this->expectException(\RuntimeException::class);
        $this->storage->absolutePath($key);
    }
}
