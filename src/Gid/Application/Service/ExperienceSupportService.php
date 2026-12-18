<?php

declare(strict_types=1);

namespace App\Gid\Application\Service;

use App\Evidence\Application\Service\EvidenceSupportStorage;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Uid\Uuid;

/**
 * Called only after the controller has resolved the authorized parent record.
 * All mutation methods require the enclosing record lock/transaction.
 * Bytes and audit metadata live in one transaction, never under public/.
 */
final class ExperienceSupportService
{
    public const MAX_FILE = 5 * 1024 * 1024;
    public const MAX_TOTAL = 25 * 1024 * 1024;
    public const MAX_FILES = 10;
    public const MAX_AUDIT = 100;

    public function __construct(private readonly EvidenceSupportStorage $validator) {}

    /** @return list<array<string,mixed>> */
    public function listForRecord(Connection $db, string $record): array
    {
        return $db->fetchAllAssociative(
            'SELECT id,original_name,mime_type,size_bytes,sha256,created_at,removed_at,removed_by FROM gid_work_experience_supports WHERE record_id=? ORDER BY created_at,id',
            [$record]
        );
    }

    public function attach(Connection $db, string $record, string $author, ?UploadedFile $file): int
    {
        if ($file === null || !$file->isValid() || (int) $file->getSize() > self::MAX_FILE) {
            return 422;
        }
        $rows = $this->listForRecord($db, $record);
        $active = array_values(array_filter($rows, static fn(array $row): bool => $row['removed_at'] === null));
        $total = 0;
        $hashes = [];
        foreach ($active as $row) {
            $total += (int) $row['size_bytes'];
            $hashes[] = (string) $row['sha256'];
        }
        if (count($rows) >= self::MAX_AUDIT || count($active) >= self::MAX_FILES || $total + (int) $file->getSize() > self::MAX_TOTAL) {
            return 422;
        }
        try {
            $candidates = $this->validator->prepareMany([$file], $hashes);
        } catch (\InvalidArgumentException) {
            return 422;
        }
        $candidate = $candidates[0] ?? null;
        if ($candidate === null) {
            return 422;
        }
        $payload = file_get_contents($file->getPathname(), false, null, 0, self::MAX_FILE + 1);
        if ($payload === false || strlen($payload) !== $candidate->sizeBytes() || hash('sha256', $payload) !== $candidate->checksumSha256()) {
            return 422;
        }
        $db->insert('gid_work_experience_supports', [
            'id' => Uuid::v7()->toRfc4122(),
            'record_id' => $record,
            'author_id' => $author,
            'original_name' => $candidate->originalName(),
            'mime_type' => $candidate->mimeType(),
            'size_bytes' => $candidate->sizeBytes(),
            'sha256' => $candidate->checksumSha256(),
            'payload' => $payload,
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ], ['payload' => ParameterType::BINARY]);
        return 200;
    }

    public function remove(Connection $db, string $record, string $author, string $support): int
    {
        if (!Uuid::isValid($support)) {
            return 404;
        }
        $changed = $db->executeStatement(
            'UPDATE gid_work_experience_supports SET removed_at=?,removed_by=?,payload=NULL WHERE id=? AND record_id=? AND removed_at IS NULL',
            [(new \DateTimeImmutable())->format('Y-m-d H:i:s'), $author, $support, $record]
        );
        return $changed === 1 ? 200 : 404;
    }

    public function download(Connection $db, string $record, string $support): Response
    {
        if (!Uuid::isValid($support)) {
            return new Response('Soporte no disponible.', 404);
        }
        $row = $db->fetchAssociative(
            'SELECT original_name,size_bytes,sha256,payload FROM gid_work_experience_supports WHERE id=? AND record_id=? AND removed_at IS NULL',
            [$support, $record]
        );
        if ($row === false) {
            return new Response('Soporte no disponible.', 404);
        }
        $payload = $row['payload'];
        if (is_resource($payload)) {
            $payload = stream_get_contents($payload, self::MAX_FILE + 1);
        }
        if (!is_string($payload) || strlen($payload) !== (int) $row['size_bytes'] || !hash_equals((string) $row['sha256'], hash('sha256', $payload))) {
            return new Response('Integridad del soporte no verificada.', 409);
        }
        $response = new Response($payload);
        // Do not render untrusted content inline or accept a user-provided response MIME type.
        $response->headers->set('Content-Type', 'application/octet-stream');
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            str_replace('%', '_', (string) $row['original_name']),
            'soporte.bin'
        ));
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; sandbox");
        $response->headers->set('Referrer-Policy', 'no-referrer');
        return $response;
    }
}
