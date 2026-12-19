<?php

declare(strict_types=1);

namespace App\Controller;

use App\Evidence\Application\Service\EvidenceSupportStorage;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Campus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{BinaryFileResponse, Request, Response, ResponseHeaderBag};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

#[Route('/institutional-environment')]
final class InstitutionalEnvironmentalController extends AbstractController
{
    private const KINDS = ['impacto','inspeccion','incidente','medicion','prae'];
    /** @return array{string, string, array<string, string>} */
    private function context(EntityManagerInterface $em): array
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $u = $this->getUser();
        if (!$u instanceof User) {
            throw $this->createAccessDeniedException();
        }
        $campuses = [];
        foreach ($em->getRepository(Campus::class)->findBy(['tenant' => $u->tenant()]) as $c) {
            $campuses[(string) $c->id()] = $c->name();
        }
        if (!$campuses) {
            throw $this->createAccessDeniedException('Sin sede institucional');
        }
        return [(string) $u->tenant()->id(),(string) $u->id(),$campuses];
    }
    /**
     * @param array<string, string> $campuses
     * @return array{string, list<string>}
     */
    private function criteria(Request $r, string $tenant, array $campuses): array
    {
        $where = 'tenant_id = ?';
        $args = [$tenant];
        foreach (['campus_id','kind','observed_on'] as $key) {
            $v = $r->query->getString($key);
            if ($v === '') {
                continue;
            }
            if ($key === 'campus_id' && !isset($campuses[$v])) {
                throw $this->createAccessDeniedException();
            }
            if ($key === 'kind' && !in_array($v, self::KINDS, true)) {
                throw $this->createNotFoundException();
            }
            $where .= ' AND ' . $key . ' = ?';
            $args[] = $v;
        }
        return [$where,$args];
    }
    #[Route('', name: 'app_env_institutional', methods: ['GET'])]
    public function index(Request $r, EntityManagerInterface $em): Response
    {
        [$tenant,,$campuses] = $this->context($em);
        [$where,$args] = $this->criteria($r, $tenant, $campuses);
        $db = $em->getConnection();
        $total = (int) $db->fetchOne('SELECT COUNT(*) FROM env_institutional_records WHERE ' . $where, $args);
        $page = min(max(1, $r->query->getInt('page', 1)), max(1, (int) ceil($total / 20)));
        $rows = $db->fetchAllAssociative('SELECT * FROM env_institutional_records WHERE ' . $where . ' ORDER BY observed_on DESC,id DESC LIMIT 20 OFFSET ' . (($page - 1) * 20), $args);
        $charts = [];
        foreach (['kind','campus_id','process_name',"DATE_FORMAT(observed_on, '%Y-%m')"] as $dimension) {
            $charts[$dimension] = $db->fetchAllAssociative('SELECT ' . $dimension . ' AS label,COUNT(*) AS total FROM env_institutional_records WHERE ' . $where . ' GROUP BY ' . $dimension . ' ORDER BY total DESC', $args);
        }
        return $this->render('environmental/index.html.twig', ['rows' => $rows,'campuses' => $campuses,'kinds' => self::KINDS,'total' => $total,'page' => $page,'pages' => max(1, (int) ceil($total / 20)),'charts' => $charts]);
    }
    #[Route('', name: 'app_env_institutional_create', methods: ['POST'])]
    public function create(Request $r, EntityManagerInterface $em, EvidenceSupportStorage $storage): Response
    {
        [$tenant,$actor,$campuses] = $this->context($em);
        if (!$this->isCsrfTokenValid('env_create', $r->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $p = $r->request;
        $campus = $p->getString('campus_id');
        $kind = $p->getString('kind');
        if (!isset($campuses[$campus]) || !in_array($kind, self::KINDS, true)) {
            return new Response('Contexto inválido', 422);
        }
        $data = [];
        foreach (['title' => 200,'description' => 10000,'process_name' => 120,'action_plan' => 10000,'responsible' => 150] as $key => $max) {
            $v = trim($p->getString($key));
            if ($v === '' || mb_strlen($v) > $max) {
                return new Response('Campo inválido: ' . $key, 422);
            } $data[$key] = $v;
        }
        foreach (['observed_on','due_on'] as $key) {
            $v = $p->getString($key);
            if ($key === 'due_on' && $v === '') {
                $data[$key] = null;
                continue;
            } $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
            if (!$d || $d->format('Y-m-d') !== $v) {
                return new Response('Fecha inválida', 422);
            } $data[$key] = $v;
        }
        $score = 1;
        foreach (['magnitude','frequency','extent','sensitivity'] as $key) {
            $v = $p->getString($key);
            if (!preg_match('/^[1-5]$/D', $v)) {
                return new Response('Valoración inválida', 422);
            } $data[$key] = (int) $v;
            $score *= (int) $v;
        }
        try {
            $candidates = $storage->prepareMany($r->files->all('supports'));
        } catch (\InvalidArgumentException $e) {
            return new Response('Soporte inválido', 422);
        }
        $id = Uuid::v7();
        $db = $em->getConnection();
        $keys = [];
        $db->beginTransaction();
        try {
            $db->insert('env_institutional_records', $data + ['id' => (string) $id,'tenant_id' => $tenant,'campus_id' => $campus,'author_id' => $actor,'kind' => $kind,'score' => $score,'created_at' => gmdate('Y-m-d H:i:s')]);
            foreach ($candidates as $c) {
                $key = $storage->store($c, Uuid::fromString($tenant), $id);
                $keys[] = $key;
                $db->insert('env_institutional_files', ['id' => (string) Uuid::v7(),'record_id' => (string) $id,'storage_key' => $key,'original_name' => $c->originalName(),'mime_type' => $c->mimeType(),'size_bytes' => $c->sizeBytes(),'checksum' => $c->checksumSha256()]);
            }
            $db->insert('env_institutional_events', ['id' => (string) Uuid::v7(),'record_id' => (string) $id,'actor_id' => $actor,'event_name' => 'CREATED','created_at' => gmdate('Y-m-d H:i:s')]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->isTransactionActive()) {
                $db->rollBack();
            } foreach ($keys as $key) {
                $storage->deleteIfExists($key);
            } throw $e;
        }
        return $this->redirectToRoute('app_env_institutional', [], 303);
    }
    #[Route('/{id}/files', name: 'app_env_institutional_files', methods: ['GET'], requirements: ['id' => '[0-9a-f-]{36}'])]
    public function files(string $id, EntityManagerInterface $em): Response
    {
        [$tenant] = $this->context($em);
        $db = $em->getConnection();
        $record = $db->fetchAssociative('SELECT * FROM env_institutional_records WHERE id=? AND tenant_id=?', [$id,$tenant]);
        if (!$record) {
            throw $this->createNotFoundException();
        }
        return $this->render('environmental/files.html.twig', ['record' => $record,'files' => $db->fetchAllAssociative('SELECT id,original_name,mime_type,size_bytes FROM env_institutional_files WHERE record_id=?', [$id])]);
    }
    #[Route('/file/{id}', name: 'app_env_institutional_download', methods: ['GET'])]
    public function download(string $id, EntityManagerInterface $em, EvidenceSupportStorage $storage): Response
    {
        [$tenant] = $this->context($em);
        $f = $em->getConnection()->fetchAssociative('SELECT f.* FROM env_institutional_files f JOIN env_institutional_records r ON r.id=f.record_id WHERE f.id=? AND r.tenant_id=?', [$id,$tenant]);
        if (!$f) {
            throw $this->createNotFoundException();
        }
        $path = $storage->absolutePath($f['storage_key']);
        $actualChecksum = is_file($path) && is_readable($path) ? hash_file('sha256', $path) : false;
        if ($actualChecksum === false || !hash_equals($f['checksum'], $actualChecksum)) {
            return new Response('Integridad inválida', 409);
        }
        $response = new BinaryFileResponse($path);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $f['original_name'], 'support.bin');
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        return $response;
    }
}
