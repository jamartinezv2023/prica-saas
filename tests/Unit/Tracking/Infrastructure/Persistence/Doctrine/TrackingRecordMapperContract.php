<?php

declare(strict_types=1);

require dirname(__DIR__, 6) . '/vendor/autoload.php';

use App\Tracking\Domain\Model\TrackingRecord;
use App\Tracking\Domain\ValueObject\TrackingCategory;
use App\Tracking\Domain\ValueObject\TrackingRecordStatus;
use App\Tracking\Infrastructure\Persistence\Doctrine\Mapper\TrackingRecordMapper;

function assertTracking(
    bool $condition,
    string $message
): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @param array{id?: string, tenantId?: string, studentId?: string, authorUserId?: string, category?: TrackingCategory, title?: string, content?: string, occurredAt?: DateTimeImmutable, createdAt?: DateTimeImmutable, academicGroupId?: string|null, subjectId?: string|null, evidenceId?: string|null} $override */
function createTrackingRecord(
    array $override = []
): TrackingRecord {
    $data = array_merge(
        [
            'id' =>
                '018f0000-0000-7000-8000-000000001001',
            'tenantId' =>
                '018f0000-0000-7000-8000-000000000001',
            'studentId' =>
                '018f0000-0000-7000-8000-000000000101',
            'authorUserId' =>
                '018f0000-0000-7000-8000-000000000201',
            'category' =>
                TrackingCategory::PEDAGOGICAL_HISTORY,
            'title' =>
                'Historia pedagogica',
            'content' =>
                'Contenido longitudinal.',
            'occurredAt' =>
                new DateTimeImmutable(
                    '2026-09-18T10:00:00-05:00'
                ),
            'createdAt' =>
                new DateTimeImmutable(
                    '2026-09-21T14:00:00-05:00'
                ),
            'academicGroupId' =>
                '018f0000-0000-7000-8000-000000000301',
            'subjectId' =>
                '018f0000-0000-7000-8000-000000000401',
            'evidenceId' =>
                '018f0000-0000-7000-8000-000000000501',
        ],
        $override
    );

    return new TrackingRecord(
        id: $data['id'],
        tenantId: $data['tenantId'],
        studentId: $data['studentId'],
        authorUserId: $data['authorUserId'],
        category: $data['category'],
        title: $data['title'],
        content: $data['content'],
        occurredAt: $data['occurredAt'],
        createdAt: $data['createdAt'],
        academicGroupId: $data['academicGroupId'],
        subjectId: $data['subjectId'],
        evidenceId: $data['evidenceId'],
    );
}

/** @param array{id?: string, tenantId?: string, studentId?: string, authorUserId?: string, category?: TrackingCategory, title?: string, content?: string, occurredAt?: DateTimeImmutable, createdAt?: DateTimeImmutable, academicGroupId?: string|null, subjectId?: string|null, evidenceId?: string|null} $override */
function assertImmutableMutationRejected(
    TrackingRecordMapper $mapper,
    TrackingRecord $original,
    array $override,
    string $field
): void {
    $entity = $mapper->toPersistence(
        $original
    );

    $forged = createTrackingRecord(
        $override
    );

    try {
        $mapper->synchronizePersistence(
            $entity,
            $forged
        );
    } catch (DomainException $exception) {
        assertTracking(
            str_contains(
                $exception->getMessage(),
                '"' . $field . '"'
            ),
            'Unexpected rejection field for ' . $field . '.'
        );

        return;
    }

    throw new RuntimeException(
        'Immutable mutation was accepted for ' .
        $field .
        '.'
    );
}

$mapper = new TrackingRecordMapper();

$record = createTrackingRecord();

$entity = $mapper->toPersistence(
    $record
);

$roundTrip = $mapper->toDomain(
    $entity
);

assertTracking(
    $roundTrip->id() === $record->id(),
    'ID round-trip failed.'
);

assertTracking(
    $roundTrip->tenantId() === $record->tenantId(),
    'Tenant round-trip failed.'
);

assertTracking(
    $roundTrip->studentId() === $record->studentId(),
    'Student round-trip failed.'
);

assertTracking(
    $roundTrip->authorUserId() === $record->authorUserId(),
    'Author round-trip failed.'
);

assertTracking(
    $roundTrip->category() ===
        TrackingCategory::PEDAGOGICAL_HISTORY,
    'Category round-trip failed.'
);

assertTracking(
    $roundTrip->status() ===
        TrackingRecordStatus::ACTIVE,
    'Active status round-trip failed.'
);

assertTracking(
    $roundTrip->title() === $record->title(),
    'Title round-trip failed.'
);

assertTracking(
    $roundTrip->content() === $record->content(),
    'Content round-trip failed.'
);

assertTracking(
    $roundTrip->occurredAt() == $record->occurredAt(),
    'Occurred-at round-trip failed.'
);

assertTracking(
    $roundTrip->createdAt() == $record->createdAt(),
    'Created-at round-trip failed.'
);

assertTracking(
    $roundTrip->academicGroupId() ===
        $record->academicGroupId(),
    'Academic group round-trip failed.'
);

assertTracking(
    $roundTrip->subjectId() ===
        $record->subjectId(),
    'Subject round-trip failed.'
);

assertTracking(
    $roundTrip->evidenceId() ===
        $record->evidenceId(),
    'Evidence round-trip failed.'
);

/*
 * Positive update:
 * status is the only mutable domain state.
 */
$record->archive();

$mapper->synchronizePersistence(
    $entity,
    $record
);

$archivedRoundTrip = $mapper->toDomain(
    $entity
);

assertTracking(
    $archivedRoundTrip->status() ===
        TrackingRecordStatus::ARCHIVED,
    'Archived status synchronization failed.'
);

/*
 * Every domain readonly field must be rejected independently.
 */
$immutableCases = [
    [
        'field' => 'id',
        'override' => [
            'id' =>
                '018f0000-0000-7000-8000-000000009001',
        ],
    ],
    [
        'field' => 'tenantId',
        'override' => [
            'tenantId' =>
                '018f0000-0000-7000-8000-000000009002',
        ],
    ],
    [
        'field' => 'studentId',
        'override' => [
            'studentId' =>
                '018f0000-0000-7000-8000-000000009003',
        ],
    ],
    [
        'field' => 'authorUserId',
        'override' => [
            'authorUserId' =>
                '018f0000-0000-7000-8000-000000009004',
        ],
    ],
    [
        'field' => 'category',
        'override' => [
            'category' =>
                TrackingCategory::COEXISTENCE,
        ],
    ],
    [
        'field' => 'title',
        'override' => [
            'title' =>
                'Forged immutable title',
        ],
    ],
    [
        'field' => 'content',
        'override' => [
            'content' =>
                'Forged immutable content',
        ],
    ],
    [
        'field' => 'occurredAt',
        'override' => [
            'occurredAt' =>
                new DateTimeImmutable(
                    '2026-09-17T10:00:00-05:00'
                ),
        ],
    ],
    [
        'field' => 'createdAt',
        'override' => [
            'createdAt' =>
                new DateTimeImmutable(
                    '2026-09-20T14:00:00-05:00'
                ),
        ],
    ],
    [
        'field' => 'academicGroupId',
        'override' => [
            'academicGroupId' => null,
        ],
    ],
    [
        'field' => 'subjectId',
        'override' => [
            'subjectId' => null,
        ],
    ],
    [
        'field' => 'evidenceId',
        'override' => [
            'evidenceId' => null,
        ],
    ],
];

foreach ($immutableCases as $case) {
    assertImmutableMutationRejected(
        $mapper,
        createTrackingRecord(),
        $case['override'],
        $case['field']
    );
}

echo "MAPPER_ROUND_TRIP=PASS\n";
echo "STATUS_ONLY_SYNCHRONIZATION=PASS\n";
echo "IMMUTABLE_FIELD_REJECTION_COUNT=12\n";
echo "IMMUTABILITY_HARDENING=PASS\n";
echo "DATABASE_MUTATION=False\n";
