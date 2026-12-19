<?php

declare(strict_types=1);

namespace App\Controller;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Institution;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\TenantBranding;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

#[Route('/platform')]
final class PlatformController extends AbstractController
{
    private const INSTITUTION_PAGE_SIZE = 25;
    #[Route('', name: 'app_platform', methods: ['GET'])]
    public function index(EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');
        $tenants = $em->getRepository(Tenant::class)->findBy([], ['name' => 'ASC']);
        $institutions = $em->getRepository(Institution::class)->findAll();
        $users = $em->getRepository(User::class)->findAll();
        $ic = [];
        $uc = [];
        $sc = ['TRIAL' => 0,'ACTIVE' => 0,'SUSPENDED' => 0,'CANCELLED' => 0];
        foreach ($institutions as $x) {
            $k = $x->tenant()->id()->toRfc4122();
            $ic[$k] = ($ic[$k] ?? 0) + 1;
        }
        foreach ($users as $x) {
            $k = $x->tenant()->id()->toRfc4122();
            $uc[$k] = ($uc[$k] ?? 0) + 1;
        }
        foreach ($tenants as $x) {
            $sc[$x->status()] = ($sc[$x->status()] ?? 0) + 1;
        }
        return $this->render('platform/index.html.twig', ['tenants' => $tenants,'institution_counts' => $ic,'user_counts' => $uc,'status_counts' => $sc]);
    }

    #[Route('/tenants/search', name: 'app_platform_tenant_search', methods: ['GET'])]
    public function tenantSearch(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');
        $query = trim((string) $request->query->get('q', ''));
        if (mb_strlen($query) < 2 || mb_strlen($query) > 100) {
            return $this->json(['results' => []]);
        }

        $escaped = str_replace(['%', '_'], '', mb_strtolower($query));
        $qb = $em->getRepository(Tenant::class)->createQueryBuilder('t');
        $tenants = $qb
            ->where($qb->expr()->orX(
                'LOWER(t.name) LIKE :term',
                'LOWER(t.slug) LIKE :term'
            ))
            ->setParameter('term', '%' . $escaped . '%')
            ->orderBy('t.name', 'ASC')
            ->setMaxResults(12)
            ->getQuery()->getResult();

        $results = [];
        foreach ($tenants as $tenant) {
            $results[] = [
                'id' => $tenant->id()->toRfc4122(),
                'name' => $tenant->name(),
                'slug' => $tenant->slug(),
                'status' => $tenant->status(),
                'url' => $this->generateUrl('app_platform_tenant_show', [
                    'id' => $tenant->id()->toRfc4122(),
                ]),
            ];
        }
        return $this->json(['results' => $results], 200, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    #[Route('/tenants/new', name: 'app_platform_tenant_new', methods: ['GET','POST'])]
    public function create(Request $r, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');
        if ($r->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('platform_tenant_new', (string) $r->request->get('_token'))) {
                throw $this->createAccessDeniedException();
            }
            $slug = mb_strtolower(trim((string) $r->request->get('slug')));
            $name = trim((string) $r->request->get('name'));
            $plan = strtoupper(trim((string) $r->request->get('plan_code', 'BASIC')));
            if ('' === $name || 1 !== preg_match('/^[a-z0-9][a-z0-9-]{1,98}[a-z0-9]$/', $slug)) {
                $this->addFlash('danger', 'Revise nombre y slug.');
            } elseif (null !== $em->getRepository(Tenant::class)->findOneBy(['slug' => $slug])) {
                $this->addFlash('danger', 'El slug ya existe.');
            } else {
                $t = new Tenant($slug, $name, $plan ?: 'BASIC');
                $em->persist($t);
                $em->persist(new TenantBranding($t));
                $em->flush();
                return $this->redirectToRoute('app_platform_tenant_show', ['id' => $t->id()->toRfc4122()]);
            }
        }
        return $this->render('platform/new.html.twig');
    }

    #[Route('/tenants/{id}', name: 'app_platform_tenant_show', requirements: ['id' => '[0-9a-fA-F-]{36}'], methods: ['GET'])]
    public function show(string $id, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');
        $t = $this->tenant($id, $em);
        return $this->render('platform/show.html.twig', ['tenant' => $t,'branding' => $em->getRepository(TenantBranding::class)->findOneBy(['tenant' => $t]),'institutions' => $em->getRepository(Institution::class)->findBy(['tenant' => $t], ['legalName' => 'ASC']),'users' => $em->getRepository(User::class)->findBy(['tenant' => $t], ['email' => 'ASC'])]);
    }

    #[Route('/tenants/{id}/profile', name: 'app_platform_tenant_profile', methods: ['POST'])]
    public function profile(string $id, Request $r, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');
        $t = $this->tenant($id, $em);
        $this->csrf($r, 'profile_' . $id);
        $t->rename((string) $r->request->get('name'));
        $t->changePlan((string) $r->request->get('plan_code'));
        $em->flush();
        return $this->redirectToRoute('app_platform_tenant_show', ['id' => $id]);
    }

    #[Route('/tenants/{id}/status', name: 'app_platform_tenant_status', methods: ['POST'])]
    public function status(string $id, Request $r, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');
        $t = $this->tenant($id, $em);
        $this->csrf($r, 'status_' . $id);
        match (strtoupper((string) $r->request->get('status'))) {
            'ACTIVE' => $t->activate(),'SUSPENDED' => $t->suspend(),'CANCELLED' => $t->cancel(),default => throw new \InvalidArgumentException('Estado no permitido')
        };
        $em->flush();
        return $this->redirectToRoute('app_platform_tenant_show', ['id' => $id]);
    }

    #[Route('/tenants/{id}/branding', name: 'app_platform_tenant_branding', methods: ['POST'])]
    public function branding(string $id, Request $r, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');
        $t = $this->tenant($id, $em);
        $this->csrf($r, 'branding_' . $id);
        $b = $em->getRepository(TenantBranding::class)->findOneBy(['tenant' => $t]);
        if (!$b instanceof TenantBranding) {
            $b = new TenantBranding($t);
            $em->persist($b);
        }
        $b->changeInstitutionShortName($this->n($r->request->get('short_name')));
        $b->changeEmailFromName($this->n($r->request->get('from_name')));
        $b->changeLogoPath($this->asset($r->request->get('logo')));
        $b->changeFaviconPath($this->asset($r->request->get('favicon')));
        $b->changeColors(strtoupper((string) $r->request->get('primary')), strtoupper((string) $r->request->get('secondary')), strtoupper((string) $r->request->get('accent')));
        $em->flush();
        return $this->redirectToRoute('app_platform_tenant_show', ['id' => $id]);
    }

    #[Route('/tenants/{id}/institutions', name: 'app_platform_institution_new', methods: ['POST'])]
    public function institution(string $id, Request $r, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');
        $t = $this->tenant($id, $em);
        $this->csrf($r, 'institution_' . $id);
        $i = new Institution($t, (string) $r->request->get('legal_name'));
        $i->changeIdentification($this->n($r->request->get('nit')), $this->n($r->request->get('dane')));
        $i->changeContact($this->n($r->request->get('email')), $this->n($r->request->get('phone')));
        $i->changeLocation($this->n($r->request->get('address')), $this->n($r->request->get('municipality')), $this->n($r->request->get('department')));
        $em->persist($i);
        $em->flush();
        return $this->redirectToRoute('app_platform_tenant_show', ['id' => $id]);
    }


    #[Route('/institutions/search', name: 'app_platform_institution_search', methods: ['GET'], priority: 10)]
    public function institutionSearch(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');
        $q = trim((string) $request->query->get('q', ''));
        if (mb_strlen($q) < 2 || mb_strlen($q) > 100) {
            return $this->json(['results' => []], 200, ['Cache-Control' => 'no-store']);
        }

        $term = mb_strtolower(str_replace(['%', '_', '\\'], '', $q));
        if (mb_strlen($term) < 2) {
            return $this->json(['results' => []], 200, ['Cache-Control' => 'no-store']);
        }
        $qb = $em->getRepository(Institution::class)->createQueryBuilder('i');
        $qb->innerJoin('i.tenant', 't')->addSelect('t');
        $qb->where($qb->expr()->orX(
            'LOWER(i.legalName) LIKE :term',
            'LOWER(i.nit) LIKE :term',
            'LOWER(i.daneCode) LIKE :term'
        ))->setParameter('term', '%' . $term . '%')
          ->orderBy('i.legalName', 'ASC')->addOrderBy('i.id', 'ASC')
          ->setMaxResults(12);

        $results = [];
        foreach ($qb->getQuery()->getResult() as $institution) {
            $id = $institution->id()->toRfc4122();
            $results[] = [
                'id' => $id,
                'name' => $institution->legalName(),
                'nit' => $institution->nit(),
                'dane' => $institution->daneCode(),
                'municipality' => $institution->municipality(),
                'department' => $institution->department(),
                'registryStatus' => $institution->registryStatus(),
                'tenantId' => $institution->tenant()->id()->toRfc4122(),
                'url' => $this->generateUrl('app_platform_institution_show', ['id' => $id]),
            ];
        }
        return $this->json(['results' => $results], 200, ['Cache-Control' => 'no-store']);
    }
    #[Route('/institutions', name: 'app_platform_institution_index', methods: ['GET'])]
    public function institutionIndex(
        Request $request,
        EntityManagerInterface $em
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');

        $page = max(1, $request->query->getInt('page', 1));
        $q = trim((string) $request->query->get('q', ''));
        $tenant = trim((string) $request->query->get('tenant', ''));
        $registryStatus = trim((string) $request->query->get('registryStatus', ''));
        $territorialEntity = trim((string) $request->query->get('territorialEntity', ''));
        $department = trim((string) $request->query->get('department', ''));
        $municipality = trim((string) $request->query->get('municipality', ''));

        $qb = $em->getRepository(Institution::class)
            ->createQueryBuilder('i')
            ->leftJoin('i.tenant', 't')
            ->addSelect('t');

        if ('' !== $q) {
            $qb->andWhere(
                'LOWER(i.legalName) LIKE LOWER(:q)'
                . ' OR LOWER(i.nit) LIKE LOWER(:q)'
                . ' OR LOWER(i.daneCode) LIKE LOWER(:q)'
            )->setParameter('q', '%' . $q . '%');
        }

        if ('' !== $tenant && Uuid::isValid($tenant)) {
            $qb->andWhere('t.id = :tenant')
                ->setParameter('tenant', Uuid::fromString($tenant));
        }

        if ('' !== $registryStatus) {
            $qb->andWhere('i.registryStatus = :registryStatus')
                ->setParameter('registryStatus', $registryStatus);
        }

        if ('' !== $territorialEntity) {
            $qb->andWhere('i.territorialEntity = :territorialEntity')
                ->setParameter('territorialEntity', $territorialEntity);
        }

        if ('' !== $department) {
            $qb->andWhere('i.department = :department')
                ->setParameter('department', $department);
        }

        if ('' !== $municipality) {
            $qb->andWhere('i.municipality = :municipality')
                ->setParameter('municipality', $municipality);
        }

        $qb->orderBy('i.legalName', 'ASC')
            ->addOrderBy('i.id', 'ASC')
            ->setFirstResult(($page - 1) * self::INSTITUTION_PAGE_SIZE)
            ->setMaxResults(self::INSTITUTION_PAGE_SIZE);

        $paginator = new Paginator($qb->getQuery());
        $total = count($paginator);
        $pages = max(
            1,
            (int) ceil($total / self::INSTITUTION_PAGE_SIZE)
        );

        $tenants = $em->getRepository(Tenant::class)
            ->findBy([], ['name' => 'ASC']);

        return $this->render(
            'platform/institution/index.html.twig',
            [
                'institutions' => $paginator,
                'tenants' => $tenants,
                'page' => $page,
                'pages' => $pages,
                'total' => $total,
                'filters' => [
                    'q' => $q,
                    'tenant' => $tenant,
                    'registryStatus' => $registryStatus,
                    'territorialEntity' => $territorialEntity,
                    'department' => $department,
                    'municipality' => $municipality,
                ],
            ]
        );
    }

    #[Route(
        '/institutions/{id}',
        name: 'app_platform_institution_show',
        requirements: ['id' => '[0-9a-fA-F-]{36}'],
        methods: ['GET']
    )]
    public function institutionShow(
        string $id,
        EntityManagerInterface $em
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');

        $institution = $this->institutionById($id, $em);

        return $this->render(
            'platform/institution/show.html.twig',
            ['institution' => $institution]
        );
    }

    #[Route(
        '/institutions/{id}/profile',
        name: 'app_platform_institution_profile',
        requirements: ['id' => '[0-9a-fA-F-]{36}'],
        methods: ['POST']
    )]
    public function institutionProfile(
        string $id,
        Request $request,
        EntityManagerInterface $em
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');

        $institution = $this->institutionById($id, $em);
        $this->csrf(
            $request,
            'platform_institution_profile_' . $id
        );

        $legalName = trim(
            (string) $request->request->get('legal_name')
        );

        $institution->rename($legalName);
        $institution->changeIdentification(
            $this->n($request->request->get('nit')),
            $this->n($request->request->get('dane_code'))
        );
        $institution->changeContact(
            $this->n($request->request->get('email')),
            $this->n($request->request->get('phone'))
        );
        $institution->changeLocation(
            $this->n($request->request->get('address')),
            $this->n($request->request->get('municipality')),
            $this->n($request->request->get('department'))
        );
        $institution->changeTimeZone(
            trim(
                (string) $request->request->get(
                    'time_zone',
                    Institution::DEFAULT_TIME_ZONE
                )
            )
        );
        $institution->changeTerritorialEntity(
            $this->n(
                $request->request->get('territorial_entity')
            )
        );

        $em->flush();

        $this->addFlash(
            'success',
            'Perfil institucional actualizado.'
        );

        return $this->redirectToRoute(
            'app_platform_institution_show',
            ['id' => $id]
        );
    }

    #[Route(
        '/institutions/{id}/registry-status',
        name: 'app_platform_institution_registry_status',
        requirements: ['id' => '[0-9a-fA-F-]{36}'],
        methods: ['POST']
    )]
    public function institutionRegistryStatus(
        string $id,
        Request $request,
        EntityManagerInterface $em
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');

        $institution = $this->institutionById($id, $em);
        $this->csrf(
            $request,
            'platform_institution_registry_status_' . $id
        );

        $registryStatus = strtoupper(
            trim(
                (string) $request->request->get(
                    'registry_status'
                )
            )
        );

        if (!in_array(
            $registryStatus,
            ['UNVERIFIED', 'VERIFIED', 'REVIEW_REQUIRED'],
            true
        )) {
            throw new \InvalidArgumentException(
                'Estado registral no permitido.'
            );
        }

        $institution->changeRegistryStatus($registryStatus);
        $em->flush();

        $this->addFlash(
            'success',
            'Estado registral actualizado.'
        );

        return $this->redirectToRoute(
            'app_platform_institution_show',
            ['id' => $id]
        );
    }

    private function institutionById(
        string $id,
        EntityManagerInterface $em
    ): Institution {
        $institution = Uuid::isValid($id)
            ? $em->getRepository(Institution::class)
                ->find(Uuid::fromString($id))
            : null;

        if (!$institution instanceof Institution) {
            throw $this->createNotFoundException();
        }

        return $institution;
    }
    private function tenant(string $id, EntityManagerInterface $em): Tenant
    {
        $t = Uuid::isValid($id) ? $em->getRepository(Tenant::class)->find(Uuid::fromString($id)) : null;
        if (!$t instanceof Tenant) {
            throw $this->createNotFoundException();
        }return $t;
    }
    private function csrf(Request $r, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, (string) $r->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }
    private function n(mixed $v): ?string
    {
        $v = trim((string) $v);
        return '' === $v ? null : $v;
    }
    private function asset(mixed $v): ?string
    {
        $v = $this->n($v);
        if (null === $v) {
            return null;
        }if (str_contains($v, '..') || preg_match('/^(https?:|data:|javascript:)/i', $v)) {
            throw new \InvalidArgumentException('Ruta no permitida');
        }return '/' . ltrim($v, '/');
    }
}
