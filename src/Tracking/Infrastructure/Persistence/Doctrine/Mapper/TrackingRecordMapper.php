<?php

declare(strict_types=1);

namespace App\Tracking\Infrastructure\Persistence\Doctrine\Mapper;

use App\Tracking\Domain\Model\TrackingRecord as DomainTrackingRecord;
use App\Tracking\Domain\ValueObject\TrackingCategory;
use App\Tracking\Domain\ValueObject\TrackingRecordStatus;
use App\Tracking\Infrastructure\Persistence\Doctrine\Entity\TrackingRecord as DoctrineTrackingRecord;
use Symfony\Component\Uid\Uuid;

final class TrackingRecordMapper
{
    public function toPersistence(
        DomainTrackingRecord $record
    ): DoctrineTrackingRecord {
        return new DoctrineTrackingRecord(
            id: Uuid::fromString($record->id()),
            tenantId: Uuid::fromString($record->tenantId()),
            studentId: Uuid::fromString($record->studentId()),
            authorUserId: Uuid::fromString($record->authorUserId()),
            category: $record->category()->value,
            status: $record->status()->value,
            title: $record->title(),
            content: $record->content(),
            occurredAt: $record->occurredAt(),
            createdAt: $record->createdAt(),
            academicGroupId: $this->uuidOrNull(
                $record->academicGroupId()
            ),
            subjectId: $this->uuidOrNull(
                $record->subjectId()
            ),
            evidenceId: $this->uuidOrNull(
                $record->evidenceId()
            ),
        );
    }

    public function synchronizePersistence(
        DoctrineTrackingRecord $entity,
        DomainTrackingRecord $record
    ): void {
        $this->assertImmutableStateMatches(
            $entity,
            $record
        );

        $entity->synchronizeStatus(
            $record->status()->value
        );
    }

    public function toDomain(
        DoctrineTrackingRecord $entity
    ): DomainTrackingRecord {
        $record = new DomainTrackingRecord(
            id: $entity->id()->toRfc4122(),
            tenantId: $entity->tenantId()->toRfc4122(),
            studentId: $entity->studentId()->toRfc4122(),
            authorUserId: $entity->authorUserId()->toRfc4122(),
            category: TrackingCategory::from(
                $entity->category()
            ),
            title: $entity->title(),
            content: $entity->content(),
            occurredAt: $entity->occurredAt(),
            createdAt: $entity->createdAt(),
            academicGroupId: $this->stringOrNull(
                $entity->academicGroupId()
            ),
            subjectId: $this->stringOrNull(
                $entity->subjectId()
            ),
            evidenceId: $this->stringOrNull(
                $entity->evidenceId()
            ),
        );

        $status = TrackingRecordStatus::from(
            $entity->status()
        );

        if ($status === TrackingRecordStatus::ARCHIVED) {
            $record->archive();
        }

        return $record;
    }

    private function assertImmutableStateMatches(
        DoctrineTrackingRecord $entity,
        DomainTrackingRecord $record
    ): void {
        $checks = [
            'id' => [
                $entity->id()->toRfc4122(),
                Uuid::fromString($record->id())->toRfc4122(),
            ],
            'tenantId' => [
                $entity->tenantId()->toRfc4122(),
                Uuid::fromString(
                    $record->tenantId()
                )->toRfc4122(),
            ],
            'studentId' => [
                $entity->studentId()->toRfc4122(),
                Uuid::fromString(
                    $record->studentId()
                )->toRfc4122(),
            ],
            'authorUserId' => [
                $entity->authorUserId()->toRfc4122(),
                Uuid::fromString(
                    $record->authorUserId()
                )->toRfc4122(),
            ],
            'category' => [
                $entity->category(),
                $record->category()->value,
            ],
            'title' => [
                $entity->title(),
                $record->title(),
            ],
            'content' => [
                $entity->content(),
                $record->content(),
            ],
            'occurredAt' => [
                $this->dateFingerprint(
                    $entity->occurredAt()
                ),
                $this->dateFingerprint(
                    $record->occurredAt()
                ),
            ],
            'createdAt' => [
                $this->dateFingerprint(
                    $entity->createdAt()
                ),
                $this->dateFingerprint(
                    $record->createdAt()
                ),
            ],
            'academicGroupId' => [
                $this->stringOrNull(
                    $entity->academicGroupId()
                ),
                $record->academicGroupId(),
            ],
            'subjectId' => [
                $this->stringOrNull(
                    $entity->subjectId()
                ),
                $record->subjectId(),
            ],
            'evidenceId' => [
                $this->stringOrNull(
                    $entity->evidenceId()
                ),
                $record->evidenceId(),
            ],
        ];

        foreach ($checks as $field => [$persisted, $incoming]) {
            if ($persisted !== $incoming) {
                throw new \DomainException(
                    sprintf(
                        'Immutable tracking field "%s" cannot be changed.',
                        $field
                    )
                );
            }
        }
    }

    private function dateFingerprint(
        \DateTimeImmutable $value
    ): string {
        return $value->format('Y-m-d\TH:i:s.uP');
    }

    private function uuidOrNull(
        ?string $value
    ): ?Uuid {
        if ($value === null) {
            return null;
        }

        return Uuid::fromString($value);
    }

    private function stringOrNull(
        ?Uuid $value
    ): ?string {
        if ($value === null) {
            return null;
        }

        return $value->toRfc4122();
    }
}
