<?php

declare(strict_types=1);

namespace App\Tests\Unit\Gid;

use App\Gid\Application\Service\AcademicCircuit;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AcademicCircuitPersistenceContractTest extends TestCase
{
    private const CONTEXT = ['tenant' => 'tenant', 'author' => 'teacher', 'assignment' => 'assignment'];
    private const RECORD = '10000000-0000-4000-8000-000000000001';

    public function testCollectionQueryPreservesAllAuthorizationPredicates(): void
    {
        $db = $this->createMock(Connection::class);
        $rows = [['id' => self::RECORD, 'category' => 'ACADEMIC']];
        $db->expects(self::once())->method('fetchAllAssociative')
            ->with(self::callback(static function (string $sql): bool {
                foreach (['tenant_id=:tenant', 'author_id=:author', 'assignment_id=:assignment', "category IN ('ACADEMIC','IMPROVEMENT')", 'ORDER BY created_at DESC, id DESC'] as $predicate) {
                    self::assertStringContainsString($predicate, $sql);
                }

                return true;
            }), self::CONTEXT)
            ->willReturn($rows);
        self::assertSame($rows, AcademicCircuit::records($db, self::CONTEXT));
    }

    public function testMalformedSourceNeverQueriesDatabase(): void
    {
        $db = $this->createMock(Connection::class);
        $db->expects(self::never())->method('fetchAssociative');
        $db->expects(self::never())->method('fetchFirstColumn');
        self::assertFalse(AcademicCircuit::allowsSource($db, self::CONTEXT, 'bad-id', 'period', 'individual', ['a']));
    }

    public function testMissingOrUnauthorizedSourceCannotResolveParticipants(): void
    {
        $db = $this->createMock(Connection::class);
        $db->expects(self::once())->method('fetchAssociative')->willReturn(false);
        $db->expects(self::never())->method('fetchFirstColumn');
        self::assertFalse(AcademicCircuit::allowsSource($db, self::CONTEXT, self::RECORD, 'period', 'individual', ['a']));
    }

    /** @return iterable<string, array{string, list<string>, string, list<string>, bool}> */
    public static function participantCases(): iterable
    {
        yield 'same selected participants in different order' => ['selected', ['a', 'b'], 'selected', ['b', 'a'], true];
        yield 'participant substituted' => ['selected', ['a', 'b'], 'selected', ['a', 'c'], false];
        yield 'scope substituted' => ['individual', ['a'], 'selected', ['a'], false];
        yield 'whole group' => ['group', [], 'group', [], true];
    }

    /**
     * @param list<string> $stored
     * @param list<string> $requested
     */
    #[DataProvider('participantCases')]
    public function testSourceRequiresScopedQueryAndExactParticipants(string $storedScope, array $stored, string $requestedScope, array $requested, bool $expected): void
    {
        $db = $this->createMock(Connection::class);
        $db->expects(self::once())->method('fetchAssociative')
            ->with(self::callback(static function (string $sql): bool {
                foreach (['id=:record', 'tenant_id=:tenant', 'author_id=:author', 'assignment_id=:assignment', 'period_id=:period', "category='ACADEMIC'"] as $predicate) {
                    self::assertStringContainsString($predicate, $sql);
                }

                return true;
            }), self::CONTEXT + ['record' => self::RECORD, 'period' => 'period'])
            ->willReturn(['id' => self::RECORD, 'scope' => $storedScope]);
        $db->expects(self::once())->method('fetchFirstColumn')
            ->with('SELECT enrollment_id FROM gid_work_participants WHERE record_id=? ORDER BY enrollment_id', [self::RECORD])
            ->willReturn($stored);
        self::assertSame($expected, AcademicCircuit::allowsSource($db, self::CONTEXT, self::RECORD, 'period', $requestedScope, $requested));
    }
}
