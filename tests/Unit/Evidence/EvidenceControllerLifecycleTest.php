<?php

declare(strict_types=1);

namespace App\Tests\Unit\Evidence;

use App\Academic\Domain\ValueObject\EducationStage;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\{AcademicGrade, AcademicGroup, AcademicPeriod, AcademicYear, Enrollment, SchoolShift, Student, Subject, SubjectArea};
use App\Controller\EvidenceController;
use App\Evidence\Application\Service\EvidenceSupportStorage;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\{AuditEvent, Evidence, EvidenceAcademicContext, EvidenceFile};
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Campus, Institution, Tenant};
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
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

final class EvidenceControllerLifecycleTest extends TestCase
{
    private Tenant $tenant;
    private User $user;
    private Campus $campus;
    private AcademicPeriod $period;
    private AcademicGroup $group;
    private Enrollment $enrollment;
    private SubjectArea $area;
    private Subject $subject;
    private Session $session;
    private RequestStack $stack;
    private string $root;
    private EvidenceSupportStorage $storage;
    /** @var list<object> */
    private array $persisted = [];
    /** @var list<object> */
    private array $removed = [];
    /** @var array<string, array<string, object>> */
    private array $reference = [];
    private int $activePeriods = 1;
    private int $flushes = 0;
    private int $commits = 0;
    private int $rollbacks = 0;
    private bool $failFlush = false;

    protected function setUp(): void
    {
        $this->tenant = new Tenant('evidence-controller-test', 'Synthetic');
        $this->tenant->activate();
        $this->user = new User($this->tenant, 'author@example.test', 'synthetic-hash');
        $this->user->activate();
        $this->campus = new Campus($this->tenant, new Institution($this->tenant, 'School'), 'Campus');
        $year = new AcademicYear($this->tenant, 2026);
        $year->activate();
        $this->period = new AcademicPeriod($this->tenant, $year, 1, 'Period', new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-12-31'));
        $this->period->activate();
        $grade = new AcademicGrade($this->tenant, '10', 'Grade', EducationStage::MEDIA, 10);
        $shift = new SchoolShift($this->tenant, $this->campus, 'AM', 'Morning');
        $this->group = new AcademicGroup($this->tenant, $year, $grade, $shift, '10-1', 'Group');
        $this->enrollment = new Enrollment($this->tenant, new Student($this->tenant, 'SYN-01', 'Student', 'Demo'), $this->group);
        $this->area = new SubjectArea($this->tenant, 'SCI', 'Science');
        $this->subject = new Subject($this->tenant, $this->area, 'PHY', 'Physics');
        foreach ([$this->campus, $this->period, $this->group, $this->enrollment, $this->area, $this->subject] as $item) {
            $this->reference[$item::class][$item->id()->toRfc4122()] = $item;
        }
        $this->session = new Session(new MockArraySessionStorage());
        $this->stack = new RequestStack();
        $this->root = sys_get_temp_dir() . '/prica-evidence-controller-' . bin2hex(random_bytes(16));
        (new Filesystem())->mkdir($this->root, 0o700);
        $this->storage = new EvidenceSupportStorage($this->root . '/private', 1024, 4096, ['text/plain' => ['txt']], ['text/plain']);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    private function controller(?User $user = null, bool $admin = false): EvidenceController
    {
        $user ??= $this->user;
        $checker = $this->createMock(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(static fn(string $attribute): bool => $attribute === 'IS_AUTHENTICATED_FULLY' || ($admin && $attribute === 'ROLE_ADMIN'));
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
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
        $controller = new EvidenceController();
        $controller->setContainer($container);

        return $controller;
    }

    /** @param array<string,mixed> $params
     * @param list<UploadedFile> $files */
    private function request(array $params = [], array $files = []): Request
    {
        if ($this->stack->getCurrentRequest() !== null) {
            $this->stack->pop();
        }
        $request = Request::create('/evidences', 'POST', $params, [], ['supports' => $files]);
        $request->setSession($this->session);
        $this->stack->push($request);

        return $request;
    }

    private function upload(string $bytes): UploadedFile
    {
        $path = $this->root . '/' . bin2hex(random_bytes(8));
        file_put_contents($path, $bytes);

        return new UploadedFile($path, 'support.txt', 'text/plain', UPLOAD_ERR_OK, true);
    }

    /** @return array<string,string> */
    private function form(): array
    {
        return [
            '_token' => 'evidence_create',
            'title' => 'Synthetic evidence',
            'description' => '  Classroom activity  ',
            'evidence_date' => '2026-05-01',
            'area_id' => $this->area->id()->toRfc4122(),
            'campus_id' => $this->campus->id()->toRfc4122(),
            'academic_group_id' => $this->group->id()->toRfc4122(),
            'enrollment_id' => $this->enrollment->id()->toRfc4122(),
            'subject_id' => $this->subject->id()->toRfc4122(),
        ];
    }

    /** @return list<object> */
    private function records(string $class): array
    {
        return array_values(array_filter($this->persisted, fn(object $entity): bool => $entity instanceof $class && !in_array($entity, $this->removed, true)));
    }

    private function evidence(): Evidence
    {
        $evidence = $this->records(Evidence::class)[0];
        self::assertInstanceOf(Evidence::class, $evidence);

        return $evidence;
    }

    private function file(): EvidenceFile
    {
        $file = $this->records(EvidenceFile::class)[0];
        self::assertInstanceOf(EvidenceFile::class, $file);

        return $file;
    }

    /** @return list<string> */
    private function events(): array
    {
        return array_map(static function (object $event): string {
            self::assertInstanceOf(AuditEvent::class, $event);

            return $event->eventCode();
        }, $this->records(AuditEvent::class));
    }

    /** @return EntityRepository<object> */
    private function repository(string $class): EntityRepository
    {
        $repo = $this->createMock(EntityRepository::class);
        $repo->method('find')->willReturnCallback(function (mixed $id) use ($class): ?object {
            $id = (string) $id;
            if (isset($this->reference[$class][$id])) {
                return $this->reference[$class][$id];
            }
            foreach ($this->records($class) as $entity) {
                if (($entity instanceof Evidence || $entity instanceof EvidenceFile) && $entity->id()->toRfc4122() === $id) {
                    return $entity;
                }
            }

            return null;
        });
        $repo->method('findBy')->willReturnCallback(function () use ($class): array {
            return isset($this->reference[$class]) ? array_values($this->reference[$class]) : $this->records($class);
        });
        $repo->method('findOneBy')->willReturnCallback(fn(): ?object => $this->records($class)[0] ?? null);
        $repo->method('count')->willReturnCallback(fn(): int => match ($class) {
            AcademicPeriod::class => $this->activePeriods,
            Campus::class => 1,
            default => count($this->records($class)),
        });

        return $repo;
    }

    private function database(): EntityManagerInterface
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->method('commit')->willReturnCallback(function (): void {
            ++$this->commits;
        });
        $connection->method('rollBack')->willReturnCallback(function (): void {
            ++$this->rollbacks;
        });
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(fn(string $class): EntityRepository => $this->repository($class));
        $em->method('getConnection')->willReturn($connection);
        $em->method('persist')->willReturnCallback(function (object $entity): void {
            $this->persisted[] = $entity;
        });
        $em->method('remove')->willReturnCallback(function (object $entity): void {
            $this->removed[] = $entity;
        });
        $em->method('flush')->willReturnCallback(function (): void {
            if ($this->failFlush) {
                throw new \RuntimeException('Simulated flush failure');
            }
            ++$this->flushes;
        });

        return $em;
    }

    public function testContextualCreationReadbackAndAuditOfSupport(): void
    {
        $controller = $this->controller();
        $em = $this->database();
        self::assertSame('evidence/form.html.twig', $controller->new($em)->getContent());
        $bytes = 'Verified evidence bytes';
        $response = $controller->create($this->request($this->form(), [$this->upload($bytes)]), $em, $this->storage);
        self::assertSame(302, $response->getStatusCode());
        $evidence = $this->evidence();
        $id = $evidence->id()->toRfc4122();
        self::assertStringContainsString($id, (string) $response->headers->get('Location'));
        self::assertSame('Classroom activity', $evidence->description());
        $context = $this->records(EvidenceAcademicContext::class)[0];
        self::assertInstanceOf(EvidenceAcademicContext::class, $context);
        self::assertSame($this->subject, $context->subject());
        self::assertSame($this->enrollment, $context->enrollment());
        self::assertSame($this->group, $context->academicGroup());
        $file = $this->file();
        self::assertSame(hash('sha256', $bytes), $file->checksumSha256());
        self::assertSame([$this->commits, $this->rollbacks], [1, 0]);
        self::assertSame('evidence/show.html.twig', $controller->show($id, $em)->getContent());
        $download = $controller->downloadSupport($id, $file->id()->toRfc4122(), $this->request(), $em, $this->storage);
        self::assertInstanceOf(BinaryFileResponse::class, $download);
        self::assertSame('nosniff', $download->headers->get('X-Content-Type-Options'));
        self::assertStringContainsString('attachment', (string) $download->headers->get('Content-Disposition'));
        self::assertSame($bytes, file_get_contents($download->getFile()->getPathname()));
        $preview = $controller->previewSupport($id, $file->id()->toRfc4122(), $em, $this->storage);
        self::assertInstanceOf(BinaryFileResponse::class, $preview);
        self::assertStringContainsString('inline', (string) $preview->headers->get('Content-Disposition'));
        self::assertSame("default-src 'none'; sandbox", $preview->headers->get('Content-Security-Policy'));
        self::assertTrue($preview->headers->hasCacheControlDirective('no-store'));
        self::assertSame(['EVIDENCE_SUPPORT_UPLOADED', 'EVIDENCE_SUPPORT_DOWNLOADED'], $this->events());
        file_put_contents($preview->getFile()->getPathname(), 'altered');
        $this->expectException(NotFoundHttpException::class);
        $controller->previewSupport($id, $file->id()->toRfc4122(), $em, $this->storage);
    }

    public function testInvalidAcademicContextNeverWrites(): void
    {
        $controller = $this->controller();
        $em = $this->database();
        $foreign = new Tenant('foreign-evidence', 'Other school');
        $foreignArea = new SubjectArea($foreign, 'X', 'Other area');
        $otherArea = new SubjectArea($this->tenant, 'OTHER', 'Other area');
        $otherSubject = new Subject($this->tenant, $otherArea, 'OTHER', 'Other subject');
        foreach ([$foreignArea, $otherSubject] as $item) {
            $this->reference[$item::class][$item->id()->toRfc4122()] = $item;
        }
        foreach ([
            ['title' => ''],
            ['evidence_date' => ''],
            ['evidence_date' => '2026-02-30'],
            ['area_id' => ''],
            ['area_id' => 'invalid'],
            ['area_id' => $foreignArea->id()->toRfc4122()],
            ['campus_id' => ''],
            ['campus_id' => 'invalid'],
            ['academic_group_id' => 'invalid'],
            ['academic_group_id' => ''],
            ['enrollment_id' => 'invalid'],
            ['subject_id' => 'invalid'],
            ['subject_id' => $otherSubject->id()->toRfc4122()],
        ] as $invalid) {
            $response = $controller->create($this->request(array_replace($this->form(), $invalid)), $em, $this->storage);
            self::assertSame(422, $response->getStatusCode());
            self::assertNotEmpty($this->session->getFlashBag()->get('error'));
        }
        $this->activePeriods = 0;
        self::assertSame(Response::HTTP_CONFLICT, $controller->new($em)->getStatusCode());
        self::assertSame([], $this->persisted);
        self::assertSame(0, $this->flushes);
    }

    public function testEditSupportsAndDeletePreserveDocumentaryIntegrity(): void
    {
        $controller = $this->controller();
        $em = $this->database();
        $controller->create($this->request($this->form()), $em, $this->storage);
        $evidence = $this->evidence();
        $id = $evidence->id()->toRfc4122();
        self::assertSame('evidence/edit.html.twig', $controller->edit($id, $em)->getContent());
        $update = ['_token' => 'evidence_update_' . $id, 'title' => 'Updated evidence', 'description' => ' ', 'evidence_date' => '2026-05-02'];
        $before = $evidence->version();
        self::assertSame(422, $controller->update($id, $this->request(array_replace($update, ['evidence_date' => 'invalid'])), $em)->getStatusCode());
        self::assertSame($before, $evidence->version());
        self::assertSame(302, $controller->update($id, $this->request($update), $em)->getStatusCode());
        self::assertSame('Updated evidence', $evidence->title());
        self::assertNull($evidence->description());
        self::assertGreaterThan($before, $evidence->version());
        $add = ['_token' => 'evidence_support_add_' . $id];
        $controller->addSupports($id, $this->request($add), $em, $this->storage);
        self::assertSame([], $this->records(EvidenceFile::class));
        $controller->addSupports($id, $this->request($add, [$this->upload('Second support')]), $em, $this->storage);
        $file = $this->file();
        $path = $this->storage->absolutePath($file->storageKey());
        $controller->addSupports($id, $this->request($add, [$this->upload('Second support')]), $em, $this->storage);
        self::assertCount(1, $this->records(EvidenceFile::class));
        $delete = ['_token' => 'evidence_delete_' . $id];
        $controller->delete($id, $this->request($delete), $em);
        self::assertSame([], $this->removed);
        $fileId = $file->id()->toRfc4122();
        $controller->deleteSupport($id, $fileId, $this->request(['_token' => 'evidence_support_delete_' . $fileId]), $em, $this->storage);
        self::assertFileDoesNotExist($path);
        $controller->delete($id, $this->request($delete), $em);
        self::assertSame([], $this->records(Evidence::class));
        self::assertSame([], $this->records(EvidenceAcademicContext::class));
        self::assertSame(['EVIDENCE_UPDATED', 'EVIDENCE_SUPPORT_UPLOADED', 'EVIDENCE_SUPPORT_DELETED', 'EVIDENCE_DELETED'], $this->events());
    }

    public function testFlushFailureRollsBackAndRemovesUncommittedSupport(): void
    {
        $em = $this->database();
        $this->failFlush = true;
        try {
            $this->controller()->create($this->request($this->form(), [$this->upload('Rollback support')]), $em, $this->storage);
            self::fail('Failure must propagate');
        } catch (\RuntimeException $exception) {
            self::assertSame('Simulated flush failure', $exception->getMessage());
        }
        self::assertSame(1, $this->rollbacks);
        self::assertSame(0, $this->commits);
        $file = $this->file();
        $this->expectException(\RuntimeException::class);
        $this->storage->absolutePath($file->storageKey());
    }

    public function testPrivateEvidenceAndForeignTenantCannotBeRead(): void
    {
        $em = $this->database();
        $this->controller()->create($this->request($this->form()), $em, $this->storage);
        $evidence = $this->evidence();
        $evidence->makePrivate();
        $another = new User($this->tenant, 'other@example.test', 'synthetic-hash');
        $outside = new User(new Tenant('outside-evidence', 'Outside'), 'outside@example.test', 'synthetic-hash');
        foreach ([$another, $outside] as $user) {
            try {
                $this->controller($user)->show($evidence->id()->toRfc4122(), $em);
                self::fail('Unauthorized read');
            } catch (NotFoundHttpException $exception) {
                self::assertSame(404, $exception->getStatusCode());
            }
        }
        $evidence->makeInstitutional();
        self::assertSame(200, $this->controller($another)->show($evidence->id()->toRfc4122(), $em)->getStatusCode());
        $this->expectException(AccessDeniedException::class);
        $this->controller($another)->edit($evidence->id()->toRfc4122(), $em);
    }

    public function testMissingCsrfRejectsCreation(): void
    {
        $this->expectException(AccessDeniedException::class);
        $this->controller()->create($this->request(array_replace($this->form(), ['_token' => 'wrong'])), $this->database(), $this->storage);
    }
}
