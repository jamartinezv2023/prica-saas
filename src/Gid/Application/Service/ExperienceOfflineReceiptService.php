<?php

declare(strict_types=1);

namespace App\Gid\Application\Service;

use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

/**
 * Online outbox receipt. The caller must first re-authorize the active teacher
 * and assignment. Only committed mutations have receipts; result revision
 * is the revision at commit, never a silently refreshed concurrency token.
 */
final class ExperienceOfflineReceiptService
{
    /** @param array<array-key,mixed> $data */
    public static function reply(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status, [
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @param array{tenant:string,author:string,assignment:string} $context
     * @param callable(Request):Response $perform
     * @param callable(array<string,mixed>):string $revision
     */
    public function execute(Connection $db, array $context, Request $r, callable $perform, callable $revision): Response
    {
        $operation = $r->request->getString('_offline_operation');
        $action = $r->request->getString('action');
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $operation) !== 1 || !in_array($action, ['save','update','attach'], true)) {
            return self::reply(['state' => 'REJECTED','code' => 'INVALID_OPERATION'], 422);
        }
        if ($r->request->getString('_offline_tenant') !== $context['tenant'] || $r->request->getString('_offline_author') !== $context['author']) {
            return self::reply(['state' => 'FORBIDDEN','code' => 'SESSION_CONTEXT_CHANGED'], 403);
        }
        // Closure is intentionally an online, interactive operation.
        if ($r->request->getString('experience_status') === 'COMPLETED') {
            return self::reply(['state' => 'REJECTED','code' => 'CLOSURE_REQUIRES_ONLINE'], 422);
        }
        $fields = $r->request->all();
        unset($fields['_token'],$fields['_offline_operation'],$fields['_offline_tenant'],$fields['_offline_author']);
        ksort($fields);
        $file = $r->files->get('support');
        $fileFingerprint = null;
        if ($action === 'attach') {
            if (!$file instanceof UploadedFile || !$file->isValid() || (int) $file->getSize() <= 0 || (int) $file->getSize() > ExperienceSupportService::MAX_FILE) {
                return self::reply(['state' => 'REJECTED','code' => 'INVALID_SUPPORT'], 422);
            }
            $hash = hash_file('sha256', $file->getPathname());
            if ($hash === false) {
                return self::reply(['state' => 'REJECTED','code' => 'INVALID_SUPPORT'], 422);
            }
            $fileFingerprint = [$file->getClientOriginalName(),(int) $file->getSize(),$hash];
        } elseif ($r->files->count() > 0) {
            return self::reply(['state' => 'REJECTED','code' => 'UNEXPECTED_SUPPORT'], 422);
        }
        try {
            $hash = hash('sha256', json_encode([$fields,$fileFingerprint], JSON_THROW_ON_ERROR));
        } catch (\JsonException) {
            return self::reply(['state' => 'REJECTED','code' => 'INVALID_ENCODING'], 422);
        }
        return $db->transactional(function (Connection $db) use ($context, $r, $operation, $action, $fields, $hash, $perform, $revision): Response {
            $key = ['tenant_id' => $context['tenant'],'author_id' => $context['author'],'operation_id' => $operation];
            // InnoDB's unique key serializes duplicate submissions of the same operation.
            $db->executeStatement(
                'INSERT INTO gid_work_experience_offline_receipts (tenant_id,author_id,operation_id,assignment_id,request_hash,created_at) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE operation_id=operation_id',
                [$context['tenant'],$context['author'],$operation,$context['assignment'],$hash,(new \DateTimeImmutable())->format('Y-m-d H:i:s')]
            );
            $receipt = $db->fetchAssociative('SELECT * FROM gid_work_experience_offline_receipts WHERE tenant_id=:tenant_id AND author_id=:author_id AND operation_id=:operation_id FOR UPDATE', $key);
            if ($receipt === false) {
                throw new \RuntimeException('Offline receipt missing');
            }
            if ($receipt['assignment_id'] !== $context['assignment'] || !hash_equals((string) $receipt['request_hash'], $hash)) {
                return self::reply(['state' => 'CONFLICT','code' => 'OPERATION_REUSED'], 409);
            }
            if (is_string($receipt['record_id']) && is_string($receipt['result_revision'])) {
                return self::reply(['state' => 'APPLIED','operation' => $operation,'record' => $receipt['record_id'],'revision' => $receipt['result_revision'],'replayed' => true]);
            }
            $record = $action === 'save' ? Uuid::v7()->toRfc4122() : $r->request->getString('record');
            if (!Uuid::isValid($record)) {
                $db->delete('gid_work_experience_offline_receipts', $key);
                return self::reply(['state' => 'REJECTED','code' => 'INVALID_RECORD'], 422);
            }
            $fields['_token'] = $r->request->getString('_token');
            $inner = $r->duplicate(null, $fields);
            // Request attributes are server-internal, not taken from POST fields.
            $inner->attributes->set('_prica_offline_new_id', $record);
            $response = $perform($inner);
            if ($response->getStatusCode() !== 303) {
                // The original operation returns 4xx without a write. Exceptions roll
                // back the outer transaction. Never persist a receipt for a rejection.
                $db->delete('gid_work_experience_offline_receipts', $key);
                $status = $response->getStatusCode();
                return self::reply(['state' => $status === 409 ? 'CONFLICT' : 'REJECTED','code' => $status === 409 ? 'REVISION_CHANGED' : 'VALIDATION_FAILED'], $status);
            }
            $row = $db->fetchAssociative('SELECT * FROM gid_work_records WHERE id=? AND tenant_id=? AND author_id=? AND assignment_id=? AND category=?', [$record,$context['tenant'],$context['author'],$context['assignment'],'EXPERIENCE']);
            if ($row === false) {
                throw new \RuntimeException('Offline result missing');
            }
            $resultRevision = $revision($row);
            $db->update('gid_work_experience_offline_receipts', ['record_id' => $record,'result_revision' => $resultRevision], $key);
            return self::reply(['state' => 'APPLIED','operation' => $operation,'record' => $record,'revision' => $resultRevision,'replayed' => false]);
        });
    }
}
