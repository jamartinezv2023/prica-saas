<?php

declare(strict_types=1);

namespace App\Controller;

use App\Evidence\Application\Receipt\EvidenceReceipt;
use App\Evidence\Application\Receipt\EvidenceReceiptBuilder;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\Evidence;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\EvidenceFile;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\TenantBranding;
use Doctrine\ORM\EntityManagerInterface;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

final class EvidenceReceiptController extends AbstractController
{
    private const UUID_REQUIREMENT = '[0-9a-fA-F-]{36}';

    #[Route(
        '/evidences/{id}/receipt',
        name: 'app_evidence_receipt',
        requirements: ['id' => self::UUID_REQUIREMENT],
        methods: ['GET'],
    )]
    public function receipt(
        string $id,
        EntityManagerInterface $entityManager,
        EvidenceReceiptBuilder $builder,
    ): Response {
        [$evidence, $files, $branding] = $this->loadReceiptContext(
            $id,
            $entityManager,
        );

        return $this->render('evidence/receipt.html.twig', [
            'receipt' => $builder->build($evidence, $files),
            'branding' => $branding,
        ]);
    }

    #[Route(
        '/evidences/{id}/receipt.pdf',
        name: 'app_evidence_receipt_pdf',
        requirements: ['id' => self::UUID_REQUIREMENT],
        methods: ['GET'],
    )]
    public function receiptPdf(
        string $id,
        EntityManagerInterface $entityManager,
        EvidenceReceiptBuilder $builder,
    ): Response {
        [$evidence, $files, $branding] = $this->loadReceiptContext(
            $id,
            $entityManager,
        );

        $receipt = $builder->build($evidence, $files);

        $html = $this->renderView('evidence/receipt_pdf.html.twig', [
            'receipt' => $receipt,
            'branding' => $branding,
        ]);

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->render();

        return new Response(
            $dompdf->output(),
            Response::HTTP_OK,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => sprintf(
                    'inline; filename="resguardo-%s.pdf"',
                    $receipt->evidenceId,
                ),
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store, max-age=0',
            ],
        );
    }

    /**
     * @return array{0:Evidence,1:list<EvidenceFile>,2:?TenantBranding}
     */
    private function loadReceiptContext(
        string $id,
        EntityManagerInterface $entityManager,
    ): array {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            throw $this->createNotFoundException();
        }

        $evidence = $entityManager
            ->getRepository(Evidence::class)
            ->find($uuid);

        if (!$evidence instanceof Evidence) {
            throw $this->createNotFoundException();
        }

        $user = $this->getUser();

        if (
            !$user instanceof User
            || !$user->tenantId()->equals($evidence->tenantId())
        ) {
            throw $this->createNotFoundException();
        }

        if ($evidence->visibility() === Evidence::VISIBILITY_PRIVATE && !$evidence->author()->id()->equals($user->id())) { throw $this->createNotFoundException(); }
        /** @var list<EvidenceFile> $files */
        $files = $entityManager
            ->getRepository(EvidenceFile::class)
            ->findBy(
                ['evidence' => $evidence],
                ['createdAt' => 'ASC'],
            );

        $branding = $entityManager
            ->getRepository(TenantBranding::class)
            ->findOneBy(['tenant' => $evidence->tenant()]);

        if (!$branding instanceof TenantBranding) {
            $branding = null;
        }

        return [$evidence, $files, $branding];
    }
}
