<?php

declare(strict_types=1);

namespace App\Tests\Unit\Gid;

use App\Evidence\Application\Service\EvidenceSupportStorage;
use App\Gid\Application\Service\ExperienceSupportService;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class ExperienceSupportServiceTest extends TestCase
{
    private const RECORD = '018f0000-0000-7000-8000-000000000001';
    private const SUPPORT = '018f0000-0000-7000-8000-000000000002';
    private const AUTHOR = '018f0000-0000-7000-8000-000000000003';
    private const BYTES = 'Evidencia sintetica de experiencia.';
    private string $root;
    private ExperienceSupportService $service;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/prica-experience-test-' . bin2hex(random_bytes(16));
        (new Filesystem())->mkdir($this->root, 0o700);
        $this->service = new ExperienceSupportService(new EvidenceSupportStorage($this->root, 1024, 1024, ['text/plain' => ['txt']], []));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    private function upload(): UploadedFile
    {
        $path = $this->root . '/local';
        file_put_contents($path, self::BYTES);

        return new UploadedFile($path, 'support.txt', 'text/plain', UPLOAD_ERR_OK, true);
    }

    public function testAttachPersistsExactRecordAuthorAndVerifiedBinaryPayload(): void
    {
        $db = $this->createMock(Connection::class);
        $db->expects(self::once())->method('fetchAllAssociative')
            ->with(self::stringContains('WHERE record_id=?'), [self::RECORD])
            ->willReturn([]);
        $db->expects(self::once())->method('insert')
            ->with('gid_work_experience_supports', self::callback(static function (array $values): bool {
                self::assertSame(self::RECORD, $values['record_id']);
                self::assertSame(self::AUTHOR, $values['author_id']);
                self::assertSame('support.txt', $values['original_name']);
                self::assertSame('text/plain', $values['mime_type']);
                self::assertSame(strlen(self::BYTES), $values['size_bytes']);
                self::assertSame(hash('sha256', self::BYTES), $values['sha256']);
                self::assertSame(self::BYTES, $values['payload']);

                return true;
            }), ['payload' => ParameterType::BINARY])->willReturn(1);
        self::assertSame(200, $this->service->attach($db, self::RECORD, self::AUTHOR, $this->upload()));
    }

    public function testMissingUploadNeverQueriesOrWrites(): void
    {
        $db = $this->createMock(Connection::class);
        $db->expects(self::never())->method('fetchAllAssociative');
        $db->expects(self::never())->method('insert');
        self::assertSame(422, $this->service->attach($db, self::RECORD, self::AUTHOR, null));
    }

    public function testDuplicateAndQuotaRejectionsNeverWrite(): void
    {
        $upload = $this->upload();
        $db = $this->createMock(Connection::class);
        $row = ['removed_at' => null, 'size_bytes' => strlen(self::BYTES), 'sha256' => hash('sha256', self::BYTES)];
        $db->expects(self::exactly(2))->method('fetchAllAssociative')
            ->willReturnOnConsecutiveCalls([$row], array_fill(0, ExperienceSupportService::MAX_FILES, $row));
        $db->expects(self::never())->method('insert');
        self::assertSame([422, 422], [
            $this->service->attach($db, self::RECORD, self::AUTHOR, $upload),
            $this->service->attach($db, self::RECORD, self::AUTHOR, $upload),
        ]);
    }

    public function testRemoveIsScopedToParentAndOnlyActiveRows(): void
    {
        $db = $this->createMock(Connection::class);
        $db->expects(self::exactly(2))->method('executeStatement')
            ->with(self::stringContains('WHERE id=? AND record_id=? AND removed_at IS NULL'), self::callback(static function (array $params): bool {
                self::assertSame(self::AUTHOR, $params[1]);
                self::assertSame(self::SUPPORT, $params[2]);
                self::assertSame(self::RECORD, $params[3]);

                return true;
            }))->willReturnOnConsecutiveCalls(1, 0);
        self::assertSame(404, $this->service->remove($db, self::RECORD, self::AUTHOR, 'bad-id'));
        self::assertSame(200, $this->service->remove($db, self::RECORD, self::AUTHOR, self::SUPPORT));
        self::assertSame(404, $this->service->remove($db, self::RECORD, self::AUTHOR, self::SUPPORT));
    }

    public function testDownloadRejectsWrongParentMissingDataAndCorruptBytes(): void
    {
        $db = $this->createMock(Connection::class);
        $db->expects(self::exactly(2))->method('fetchAssociative')
            ->with(self::stringContains('id=? AND record_id=? AND removed_at IS NULL'), [self::SUPPORT, self::RECORD])
            ->willReturnOnConsecutiveCalls(false, [
                'original_name' => 'support.txt',
                'size_bytes' => strlen(self::BYTES),
                'sha256' => hash('sha256', self::BYTES),
                'payload' => str_repeat('x', strlen(self::BYTES)),
            ]);
        self::assertSame(404, $this->service->download($db, self::RECORD, 'bad-id')->getStatusCode());
        self::assertSame(404, $this->service->download($db, self::RECORD, self::SUPPORT)->getStatusCode());
        self::assertSame(409, $this->service->download($db, self::RECORD, self::SUPPORT)->getStatusCode());
    }

    public function testDownloadOfBinaryStreamUsesAttachmentAndNoStore(): void
    {
        $stream = fopen('php://temp', 'w+b');
        self::assertIsResource($stream);
        try {
            fwrite($stream, self::BYTES);
            rewind($stream);
            $db = $this->createMock(Connection::class);
            $db->expects(self::once())->method('fetchAssociative')
                ->with(self::stringContains('id=? AND record_id=?'), [self::SUPPORT, self::RECORD])
                ->willReturn([
                    'original_name' => 'support.txt',
                    'size_bytes' => strlen(self::BYTES),
                    'sha256' => hash('sha256', self::BYTES),
                    'payload' => $stream,
                ]);
            $response = $this->service->download($db, self::RECORD, self::SUPPORT);
            self::assertSame(200, $response->getStatusCode());
            self::assertSame(self::BYTES, $response->getContent());
            self::assertSame('application/octet-stream', $response->headers->get('Content-Type'));
            self::assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
            self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
            self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
            self::assertSame("default-src 'none'; sandbox", $response->headers->get('Content-Security-Policy'));
        } finally {
            fclose($stream);
        }
    }
}
