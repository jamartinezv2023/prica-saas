<?php

declare(strict_types=1);

namespace App\Tracking\Application\Query;

final readonly class EnvironmentalTrackingCriteria
{
    /** @param array<string,array{subjects:list<string>,students:list<string>}> $scope */
    public function __construct(
        public string $tenantId,
        public ?string $studentId = null,
        public ?string $academicGroupId = null,
        public ?string $subjectId = null,
        public ?string $evidenceId = null,
        public ?\DateTimeImmutable $from = null,
        public ?\DateTimeImmutable $to = null,
        public int $limit = 50,
        public int $offset = 0,
        public array $scope = [],
        public ?string $recordId = null,
    ) {
        if (trim($this->tenantId) === '') {
            throw new \InvalidArgumentException(
                'Tenant identifier is required.'
            );
        }

        if ($this->limit < 1 || $this->limit > 200) {
            throw new \InvalidArgumentException(
                'Environmental query limit must be between 1 and 200.'
            );
        }

        if ($this->offset < 0) {
            throw new \InvalidArgumentException(
                'Environmental query offset cannot be negative.'
            );
        }

        if (
            null !== $this->from
            && null !== $this->to
            && $this->from > $this->to
        ) {
            throw new \InvalidArgumentException(
                'Environmental date range is invalid.'
            );
        }
    }
}
