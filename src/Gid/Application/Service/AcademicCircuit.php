<?php

declare(strict_types=1);

namespace App\Gid\Application\Service;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\TeachingAssignment;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\EvidenceAcademicContext;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/** Explicit links between existing work records, without copying or duplicating them. */
final class AcademicCircuit
{
    public const ALERTS = ['NONE', 'MONITOR', 'PRIORITY'];

    public static function validAlert(string $alert): bool
    {
        return in_array($alert, self::ALERTS, true);
    }

    /**
     * @param array<array-key,string> $source
     * @param array<array-key,string> $target
     */
    public static function sameParticipants(string $sourceScope, array $source, string $targetScope, array $target): bool
    {
        sort($source);
        sort($target);
        return $sourceScope === $targetScope && $source === $target;
    }

    /** @param array<array-key,string> $participants */
    public static function evidenceScopeMatches(?string $enrollment, string $scope, array $participants): bool
    {
        return $enrollment === null || ($scope === 'individual' && $participants === [$enrollment]);
    }

    /**
     * @param array<string,string> $context
     * @return list<array<string,mixed>>
     */
    public static function records(Connection $db, array $context): array
    {
        return $db->fetchAllAssociative(
            "SELECT id, category, scope, period_id, title, description, details, created_at FROM gid_work_records
             WHERE tenant_id=:tenant AND author_id=:author AND assignment_id=:assignment
             AND category IN ('ACADEMIC','IMPROVEMENT') ORDER BY created_at DESC, id DESC",
            $context
        );
    }

    /**
     * @param array<string,string> $context
     * @param array<array-key,string> $participants
     */
    public static function allowsSource(Connection $db, array $context, string $source, string $period, string $scope, array $participants): bool
    {
        if (!Uuid::isValid($source)) {
            return false;
        }
        $row = $db->fetchAssociative(
            "SELECT id, scope FROM gid_work_records WHERE id=:record AND tenant_id=:tenant AND author_id=:author
             AND assignment_id=:assignment AND period_id=:period AND category='ACADEMIC'",
            $context + ['record' => $source, 'period' => $period]
        );
        return $row !== false && self::sameParticipants(
            (string) $row['scope'],
            self::participants($db, $source),
            $scope,
            $participants
        );
    }

    /** @return list<string> */
    public static function participants(Connection $db, string $id): array
    {
        return array_map('strval', $db->fetchFirstColumn('SELECT enrollment_id FROM gid_work_participants WHERE record_id=? ORDER BY enrollment_id', [$id]));
    }

    /**
     * @return array<string,array{title:string,period:string,enrollment:?string}>
     */
    public static function evidences(EntityManagerInterface $em, User $user, TeachingAssignment $assignment): array
    {
        $group = $assignment->academicGroup();
        $subject = $assignment->subject();
        $tenant = $user->tenantId();
        $result = [];
        $contexts = $em->getRepository(EvidenceAcademicContext::class)->findBy([
            'tenant' => $user->tenant(), 'academicGroup' => $group, 'subject' => $subject,
        ]);
        foreach ($contexts as $context) {
            $evidence = $context->evidence();
            $period = $evidence->academicPeriod();
            if (!$evidence->tenantId()->equals($tenant)
                || !$period->tenant()->id()->equals($tenant)
                || !$evidence->campusId()->equals($group->campus()->id())
                || !$evidence->areaId()->equals($subject->subjectArea()->id())
                || !$period->academicYear()->id()->equals($group->academicYear()->id())
                || !($evidence->isRegistered() || $evidence->isInReview() || $evidence->isValidated())
                || !($evidence->isInstitutional() || ($evidence->isPrivate() && $evidence->authorUserId()->equals($user->id())))) {
                continue;
            }
            $enrollment = $context->enrollment();
            if ($enrollment !== null && (!$enrollment->tenant()->id()->equals($tenant)
                || !$enrollment->academicGroup()->id()->equals($group->id())
                || !$enrollment->student()->tenant()->id()->equals($tenant))) {
                continue;
            }
            $result[$evidence->id()->toRfc4122()] = [
                'title' => $evidence->title(), 'period' => $period->id()->toRfc4122(),
                'enrollment' => $enrollment?->id()->toRfc4122(),
            ];
        }
        return $result;
    }

    /**
     * @param array<string,array{title:string,period:string,enrollment:?string}> $evidences
     * @param array<array-key,string> $participants
     */
    public static function allowsEvidence(array $evidences, string $id, string $period, string $scope, array $participants): bool
    {
        $item = $evidences[$id] ?? null;
        return $item !== null && $item['period'] === $period
            && self::evidenceScopeMatches($item['enrollment'], $scope, $participants);
    }
}
