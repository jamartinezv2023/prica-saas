<?php

declare(strict_types=1);

namespace App\Controller;

use App\Evidence\Application\Query\EvidenceSearch;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

final class EvidenceReportController extends AbstractController
{
    #[Route(
        '/evidences/export.csv',
        name: 'app_evidences_export_csv',
        methods: ['GET']
    )]
    public function csv(
        Request $request,
        EvidenceSearch $evidenceSearch
    ): Response {
        $user = $this->authenticatedUser();
        $filters = $evidenceSearch->normalizeFilters($request->query->all());
        $evidences = $evidenceSearch->search($user->tenant(), $filters, $user);

        if ('xlsx' === $request->query->get('format')) {
            return $this->xlsx($evidences);
        }

        $response = new StreamedResponse(
            function () use ($evidences): void {
                $stream = fopen('php://output', 'wb');

                if (false === $stream) {
                    throw new \RuntimeException(
                        'No fue posible abrir la salida CSV.'
                    );
                }

                fwrite($stream, "\xEF\xBB\xBF");
                fputcsv(
                    $stream,
                    [
                        'UUID',
                        'Fecha',
                        'Título',
                        'Sede',
                        'Área',
                        'Período',
                        'Estado',
                        'Visibilidad',
                        'Versión',
                    ],
                    ';',
                    '"',
                    '\\'
                );

                foreach ($evidences as $evidence) {
                    fputcsv(
                        $stream,
                        [
                            $this->csvCell($evidence->id()->toRfc4122()),
                            $this->csvCell(
                                $evidence->evidenceDate()->format('Y-m-d')
                            ),
                            $this->csvCell($evidence->title()),
                            $this->csvCell($evidence->campus()->name()),
                            $this->csvCell($evidence->area()->name()),
                            $this->csvCell(
                                $evidence->academicPeriod()->name()
                            ),
                            $this->csvCell($evidence->status()),
                            $this->csvCell($evidence->visibility()),
                            (string) $evidence->version(),
                        ],
                        ';',
                        '"',
                        '\\'
                    );
                }

                fclose($stream);
            }
        );

        $response->headers->set(
            'Content-Type',
            'text/csv; charset=UTF-8'
        );
        $response->headers->set(
            'Content-Disposition',
            'attachment; filename="evidencias-filtradas.csv"'
        );
        $response->headers->set(
            'Cache-Control',
            'private, no-store, max-age=0'
        );

        return $response;
    }

    #[Route(
        '/evidences/report.pdf',
        name: 'app_evidences_report_pdf',
        methods: ['GET']
    )]
    public function pdf(
        Request $request,
        EvidenceSearch $evidenceSearch
    ): Response {
        $user = $this->authenticatedUser();
        $filters = $evidenceSearch->normalizeFilters($request->query->all());
        $evidences = $evidenceSearch->search($user->tenant(), $filters, $user);
        $summary = $evidenceSearch->summary($evidences);

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(
            $this->renderView(
                'evidence/report_pdf.html.twig',
                [
                    'institutionName' => $user->tenant()->name(),
                    'filters' => $filters,
                    'evidences' => $evidences,
                    'summary' => $summary,
                    'generatedAt' => new \DateTimeImmutable(),
                ]
            ),
            'UTF-8'
        );
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans')
            ?? $dompdf->getFontMetrics()->getFont('Helvetica');
        if (null === $font) {
            throw new \RuntimeException('No hay una fuente PDF disponible.');
        }
        $dompdf->getCanvas()->page_text(700, 570, 'PRICA | {PAGE_NUM}/{PAGE_COUNT}', $font, 8);

        return new Response(
            $dompdf->output(),
            Response::HTTP_OK,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' =>
                    'inline; filename="reporte-evidencias.pdf"',
                'Cache-Control' => 'private, no-store, max-age=0',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    private function authenticatedUser(): User
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException(
                'No existe un usuario institucional autenticado.'
            );
        }

        return $user;
    }

    private function csvCell(string $value): string
    {
        if (
            '' !== $value
            && in_array($value[0], ['=', '+', '-', '@'], true)
        ) {
            return "'" . $value;
        }

        return $value;
    }

    /** @param list<\App\Evidence\Infrastructure\Persistence\Doctrine\Entity\Evidence> $evidences */
    private function xlsx(array $evidences): Response
    {
        $rows = [['UUID','Fecha','Título','Sede','Área','Período','Estado','Visibilidad','Versión']];
        foreach ($evidences as $e) {
            $rows[] = [$e->id()->toRfc4122(), $e->evidenceDate()->format('Y-m-d'), $e->title(), $e->campus()->name(), $e->area()->name(), $e->academicPeriod()->name(), $e->status(), $e->visibility(), (string) $e->version()];
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="1" width="39" customWidth="1"/><col min="2" max="2" width="15" customWidth="1"/><col min="3" max="3" width="65" customWidth="1"/><col min="4" max="9" width="22" customWidth="1"/></cols><sheetData>';
        foreach ($rows as $i => $row) {
            $n = $i + 1;
            $xml .= '<row r="' . $n . '">';
            foreach ($row as $j => $value) {
                $value = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? '';
                if ($i > 0 && $j === 8) {
                    $xml .= '<c r="I' . $n . '" t="n"><v>' . (int) $value . '</v></c>';
                    continue;
                }
                $xml .= '<c r="' . chr(65 + $j) . $n . '" t="inlineStr"><is><t xml:space="preserve">' . htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></is></c>';
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData><autoFilter ref="A1:I' . count($rows) . '"/></worksheet>';
        $tmp = tempnam(sys_get_temp_dir(), 'prica-xlsx-');
        if (false === $tmp) {
            throw new \RuntimeException('XLSX_TEMP');
        }
        try {
            $zip = new \ZipArchive();
            if (true !== $zip->open($tmp, \ZipArchive::OVERWRITE)) {
                throw new \RuntimeException('XLSX_OPEN');
            }
            $parts = [
                '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
                '_rels/.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
                'xl/workbook.xml' => '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Evidencias" sheetId="1" r:id="rId1"/></sheets></workbook>',
                'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
                'xl/worksheets/sheet1.xml' => $xml,
            ];
            foreach ($parts as $name => $bytes) {
                if (!$zip->addFromString($name, $bytes)) {
                    throw new \RuntimeException('XLSX_PART');
                }
            }
            if (!$zip->close()) {
                throw new \RuntimeException('XLSX_CLOSE');
            }
            $bytes = file_get_contents($tmp);
            if (false === $bytes) {
                throw new \RuntimeException('XLSX_READ');
            }
            return new Response($bytes, 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','Content-Disposition' => 'attachment; filename="evidencias.xlsx"','Cache-Control' => 'private, no-store, max-age=0','X-Content-Type-Options' => 'nosniff']);
        } finally {
            unlink($tmp);
        }
    }
}
