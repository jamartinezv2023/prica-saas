<?php

declare(strict_types=1);

namespace App\Tests\Unit\Evidence;

use App\Evidence\Application\Service\EvidenceSupportStorage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\Uuid;

final class EvidenceSupportStorageTest extends TestCase
{
    private string $root;
    private EvidenceSupportStorage $storage;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/prica-storage-test-' . bin2hex(random_bytes(16));
        (new Filesystem())->mkdir($this->root, 0o700);
        $this->storage = new EvidenceSupportStorage($this->root . '/private', 80, 100, ['text/plain' => ['txt']], ['text/plain']);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    private function upload(string $content, string $name = 'soporte.txt', int $error = UPLOAD_ERR_OK): UploadedFile
    {
        $path = $this->root . '/' . bin2hex(random_bytes(8));
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, 'text/plain', $error, true);
    }

    public function testStoresPrivateBytesWithVerifiedHashAndControlledDeletion(): void
    {
        $bytes = "Evidencia docente sintetica.\n";
        $file = $this->upload($bytes, 'C:\\fakepath\\soporte.TXT');
        $candidates = $this->storage->prepareMany([null, $file]);
        self::assertCount(1, $candidates);
        $candidate = $candidates[0];
        self::assertSame('soporte.TXT', $candidate->originalName());
        self::assertSame('txt', $candidate->extension());
        self::assertSame('text/plain', $candidate->mimeType());
        self::assertSame(strlen($bytes), $candidate->sizeBytes());
        self::assertSame(hash('sha256', $bytes), $candidate->checksumSha256());
        self::assertSame($file, $candidate->uploadedFile());
        $tenant = Uuid::v4();
        $evidence = Uuid::v4();
        $key = $this->storage->store($candidate, $tenant, $evidence);
        self::assertStringStartsWith($tenant->toRfc4122() . '/' . $evidence->toRfc4122() . '/' . substr(hash('sha256', $bytes), 0, 2) . '/', $key);
        $path = $this->storage->absolutePath($key);
        self::assertSame($bytes, file_get_contents($path));
        self::assertSame(hash('sha256', $bytes), hash_file('sha256', $path));
        self::assertTrue($this->storage->isPreviewable(' TEXT/PLAIN '));
        self::assertFalse($this->storage->isPreviewable('text/html'));
        $this->storage->deleteIfExists($key);
        $this->storage->deleteIfExists($key);
        self::assertFileDoesNotExist($path);
        $this->expectException(\RuntimeException::class);
        $this->storage->absolutePath($key);
    }

    /** @return iterable<string, array{string, string, int, string}> */
    public static function invalidUploads(): iterable
    {
        yield 'failed transfer' => ['some text', 'a.txt', UPLOAD_ERR_PARTIAL, 'No fue posible recibir'];
        yield 'empty' => ['', 'a.txt', UPLOAD_ERR_OK, 'archivos vacíos'];
        yield 'size limit' => [str_repeat('a', 81), 'a.txt', UPLOAD_ERR_OK, 'límite individual'];
        yield 'extension mismatch' => ['some text', 'a.php', UPLOAD_ERR_OK, 'no corresponde'];
        yield 'missing extension' => ['some text', 'a', UPLOAD_ERR_OK, 'no corresponde'];
        yield 'real MIME mismatch' => ["\x00\x01\x02\x03\x04", 'a.txt', UPLOAD_ERR_OK, 'no está permitido'];
        yield 'name too long' => ['some text', str_repeat('a', 256) . '.txt', UPLOAD_ERR_OK, '255 caracteres'];
    }

    #[DataProvider('invalidUploads')]
    public function testRejectsInvalidUpload(string $bytes, string $name, int $error, string $message): void
    {
        $file = $this->upload($bytes, $name, $error);
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        $this->storage->prepareMany([$file]);
    }

    public function testRejectsAggregateSize(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('límite total');
        $this->storage->prepareMany([$this->upload(str_repeat('a', 60)), $this->upload(str_repeat('b', 60))]);
    }

    public function testRejectsDuplicateAgainstPersistedChecksum(): void
    {
        $bytes = 'Contenido repetido.';
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('duplicado');
        $this->storage->prepareMany([$this->upload($bytes)], [hash('sha256', $bytes)]);
    }

    public function testRejectsTraversalBeforeFilesystemAccess(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->storage->absolutePath('../../outside.txt');
    }

    public function testChangedSourceCannotBeStoredAsVerifiedEvidence(): void
    {
        $upload = $this->upload('original content');
        $candidate = $this->storage->prepareMany([$upload])[0];
        file_put_contents($upload->getPathname(), 'altered content');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('SHA-256');
        $this->storage->store($candidate, Uuid::v4(), Uuid::v4());
    }
}
