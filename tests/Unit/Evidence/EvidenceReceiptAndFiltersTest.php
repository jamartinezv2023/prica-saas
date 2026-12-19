<?php

declare(strict_types=1);

namespace App\Tests\Unit\Evidence;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\{AcademicPeriod, AcademicYear, SubjectArea};
use App\Controller\EvidenceReceiptController;
use App\Evidence\Application\Query\EvidenceSearch;
use App\Evidence\Application\Receipt\{EvidenceReceipt, EvidenceReceiptBuilder};
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\{Evidence, EvidenceFile};
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\{Person, User};
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Campus, Institution, Tenant, TenantBranding};
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Twig\Environment;

final class EvidenceReceiptAndFiltersTest extends TestCase
{
    private Tenant $tenant;
    private User $author;
    private Evidence $evidence;
    private EvidenceFile $file;
    private TenantBranding $branding;
    /** @var array<string,mixed> */
    private array $view = [];

    protected function setUp(): void
    {
        $this->tenant = new Tenant('receipt-synthetic', 'School');
        $person = new Person($this->tenant, 'Synthetic', 'Teacher');
        $this->author = new User($this->tenant, 'receipt@example.test', 'synthetic-hash', $person);
        $institution = new Institution($this->tenant, 'Synthetic institution');
        $institution->changeTimeZone('America/Bogota');
        $campus = new Campus($this->tenant, $institution, 'Campus');
        $year = new AcademicYear($this->tenant, 2026);
        $period = new AcademicPeriod($this->tenant, $year, 1, 'Period', new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-12-31'));
        $area = new SubjectArea($this->tenant, 'SCI', 'Science');
        $this->evidence = new Evidence($this->tenant, $this->author, $campus, $period, $area, 'Synthetic evidence', 'Teaching activity', new \DateTimeImmutable('2026-12-18'));
        $this->evidence->register();
        $this->file = new EvidenceFile($this->tenant, $this->evidence, 'SUPPORT', 'synthetic/file.txt', 'support.txt', 'txt', 'text/plain', 7, hash('sha256', 'support'));
        $this->branding = new TenantBranding($this->tenant);
    }

    private function controller(?User $user): EvidenceReceiptController
    {
        $tokens = new TokenStorage();
        if ($user !== null) {
            $tokens->setToken(new UsernamePasswordToken($user, 'main', ['ROLE_USER']));
        }
        $twig = $this->createMock(Environment::class);
        $twig->method('render')->willReturnCallback(function (string $template, array $view): string {
            $this->view = $view;

            return str_ends_with($template, '_pdf.html.twig') ? '<html><body><p>Synthetic evidence receipt</p></body></html>' : $template;
        });
        $container = new ContainerBuilder();
        $container->set('security.token_storage', $tokens);
        $container->set('twig', $twig);
        $controller = new EvidenceReceiptController();
        $controller->setContainer($container);

        return $controller;
    }

    private function database(): EntityManagerInterface
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(function (string $class): EntityRepository {
            $repo = $this->createMock(EntityRepository::class);
            $repo->method('find')->willReturnCallback(fn(mixed $id): ?Evidence => $class === Evidence::class && (string) $id === $this->evidence->id()->toRfc4122() ? $this->evidence : null);
            $repo->method('findBy')->willReturnCallback(function (array $criteria) use ($class): array {
                if ($class === EvidenceFile::class) {
                    self::assertSame($this->evidence, $criteria['evidence']);

                    return [$this->file];
                }
                self::assertSame($this->tenant, $criteria['tenant']);

                return [];
            });
            $repo->method('findOneBy')->willReturnCallback(function (array $criteria) use ($class): ?TenantBranding {
                self::assertSame(TenantBranding::class, $class);
                self::assertSame($this->tenant, $criteria['tenant']);

                return $this->branding;
            });

            return $repo;
        });

        return $em;
    }

    public function testReceiptPreservesEvidenceIdentityVersionAndSupportChecksum(): void
    {
        $controller = $this->controller($this->author);
        $em = $this->database();
        $builder = new EvidenceReceiptBuilder();
        $id = $this->evidence->id()->toRfc4122();
        self::assertSame(200, $controller->receipt($id, $em, $builder)->getStatusCode());
        $receipt = $this->view['receipt'];
        self::assertInstanceOf(EvidenceReceipt::class, $receipt);
        self::assertSame($this->branding, $this->view['branding']);
        self::assertSame('EVID-' . strtoupper($id), $receipt->receiptCode);
        self::assertSame('Synthetic institution', $receipt->institutionName);
        self::assertSame('Synthetic Teacher', $receipt->authorName);
        self::assertSame('2026-12-18', $receipt->evidenceDate->format('Y-m-d'));
        self::assertSame(2026, $receipt->academicYear);
        self::assertSame(Evidence::STATUS_REGISTERED, $receipt->status);
        self::assertSame($this->evidence->version(), $receipt->version);
        $zone = $receipt->renderedAt->getTimezone();
        self::assertInstanceOf(\DateTimeZone::class, $zone);
        self::assertSame('America/Bogota', $zone->getName());
        self::assertCount(1, $receipt->supports);
        self::assertSame('support.txt', $receipt->supports[0]['originalName']);
        self::assertSame(hash('sha256', 'support'), $receipt->supports[0]['checksumSha256']);
        self::assertSame('7', $receipt->supports[0]['sizeBytes']);
        $pdf = $controller->receiptPdf($id, $em, $builder);
        self::assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        self::assertSame('nosniff', $pdf->headers->get('X-Content-Type-Options'));
        self::assertTrue($pdf->headers->hasCacheControlDirective('no-store'));
        $bytes = $pdf->getContent();
        self::assertIsString($bytes);
        self::assertStringStartsWith('%PDF-', $bytes);
    }

    public function testPrivateReceiptIsOnlyAvailableToAuthor(): void
    {
        $sameTenant = new User($this->tenant, 'colleague@example.test', 'synthetic-hash');
        $foreign = new User(new Tenant('foreign-school', 'Foreign school'), 'other@example.test', 'synthetic-hash');
        $em = $this->database();
        $builder = new EvidenceReceiptBuilder();
        $id = $this->evidence->id()->toRfc4122();
        self::assertSame(200, $this->controller($sameTenant)->receipt($id, $em, $builder)->getStatusCode());
        $this->evidence->makePrivate();
        foreach ([$sameTenant, $foreign, null] as $viewer) {
            try {
                $this->controller($viewer)->receipt($id, $em, $builder);
                self::fail('Private receipt exposed to unauthorized viewer');
            } catch (NotFoundHttpException $e) {
                self::assertSame(404, $e->getStatusCode());
            }
        }
        self::assertSame(200, $this->controller($this->author)->receipt($id, $em, $builder)->getStatusCode());
        $this->expectException(NotFoundHttpException::class);
        $this->controller($this->author)->receipt('invalid-id', $em, $builder);
    }

    public function testFiltersNormalizeDatesChoicesIdentifiersAndSummarizeRealStates(): void
    {
        $search = new EvidenceSearch($this->database());
        $filters = $search->normalizeFilters(['q' => ' ' . str_repeat('á', 200) . ' ', 'campus' => strtoupper($this->evidence->campusId()->toRfc4122()), 'grade' => 'invalid', 'stage' => 'MEDIA', 'status' => 'BOGUS', 'visibility' => 'PRIVATE', 'from' => '2026-12-31', 'to' => '2026-01-01']);
        self::assertSame(180, mb_strlen($filters['q']));
        self::assertSame($this->evidence->campusId()->toRfc4122(), $filters['campus']);
        self::assertSame('', $filters['grade']);
        self::assertSame('MEDIA', $filters['stage']);
        self::assertSame('', $filters['status']);
        self::assertSame('PRIVATE', $filters['visibility']);
        self::assertSame('2026-01-01', $filters['from']);
        self::assertSame('2026-12-31', $filters['to']);
        self::assertSame('', $search->normalizeFilters(['from' => '2026-02-31'])['from']);
        $options = $search->filterOptions($this->tenant);
        self::assertContains(Evidence::STATUS_REGISTERED, $options['statuses']);
        self::assertContains('PRIVATE', $options['visibilities']);
        self::assertCount(4, $options['stages']);
        $summary = $search->summary([$this->evidence]);
        self::assertSame(1, $summary['total']);
        self::assertSame(1, $summary['byStatus'][Evidence::STATUS_REGISTERED]);
        self::assertSame(0, $summary['byStatus'][Evidence::STATUS_DRAFT]);
    }
}
