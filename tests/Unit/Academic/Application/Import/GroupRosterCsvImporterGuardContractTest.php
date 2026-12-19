<?php

declare(strict_types=1);

namespace App\Tests\Unit\Academic\Application\Import;

use PHPUnit\Framework\TestCase;

final class GroupRosterCsvImporterGuardContractTest extends TestCase
{
    private static function source(): string
    {
        $path = dirname(__DIR__, 5) . '/src/Academic/Application/Import/GroupRosterCsvImporter.php';
        $source = file_get_contents($path);
        self::assertIsString($source);
        return $source;
    }

    public function testImportRejectsNonActiveEnrollmentsWithoutCallingActivate(): void
    {
        $source = self::source();
        self::assertStringNotContainsString('$enrollment->activate()', $source);
        self::assertStringContainsString('Enrollment::STATUS_ACTIVE !== $enrollment->status()', $source);
        self::assertStringContainsString('throw new \\DomainException(sprintf(', $source);
    }

    public function testImportRetainsTransactionalRollbackAndCommit(): void
    {
        $source = self::source();
        self::assertStringContainsString('$connection->beginTransaction()', $source);
        self::assertStringContainsString('$connection->rollBack()', $source);
        self::assertStringContainsString('$connection->commit()', $source);
        self::assertStringContainsString('$this->entityManager->clear()', $source);
    }

    public function testDocumentConflictIsGuardedInImportAndPreview(): void
    {
        $source = self::source();
        self::assertSame(2, substr_count($source, 'Conflicto de identidad: documento diferente'));
        self::assertSame(2, substr_count($source, 'Enrollment::STATUS_ACTIVE !== $enrollment->status()'));
    }
}
