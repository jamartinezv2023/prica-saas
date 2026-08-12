<?php

declare(strict_types=1);

namespace App\Evidence\Infrastructure\Persistence\Doctrine\Entity;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicPeriod;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\SubjectArea;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Campus;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'evidences')]
#[ORM\Index(
    name: 'fk_evidence_area',
    columns: ['area_id']
)]
#[ORM\Index(
    name: 'fk_evidence_author',
    columns: ['author_user_id']
)]
#[ORM\Index(
    name: 'fk_evidence_campus',
    columns: ['campus_id']
)]
#[ORM\Index(
    name: 'fk_evidence_period',
    columns: ['academic_period_id']
)]
#[ORM\Index(
    name: 'idx_evidence_tenant_area',
    columns: ['tenant_id', 'area_id']
)]
#[ORM\Index(
    name: 'idx_evidence_tenant_author',
    columns: ['tenant_id', 'author_user_id']
)]
#[ORM\Index(
    name: 'idx_evidence_tenant_date',
    columns: ['tenant_id', 'evidence_date']
)]
#[ORM\Index(
    name: 'idx_evidence_tenant_status',
    columns: ['tenant_id', 'status']
)]
final class Evidence
{
    public const STATUS_DRAFT = 'DRAFT';
    public const STATUS_REGISTERED = 'REGISTERED';
    public const STATUS_IN_REVIEW = 'IN_REVIEW';
    public const STATUS_VALIDATED = 'VALIDATED';
    public const STATUS_REJECTED = 'REJECTED';
    public const STATUS_ARCHIVED = 'ARCHIVED';

    public const VISIBILITY_PRIVATE = 'PRIVATE';
    public const VISIBILITY_INSTITUTIONAL = 'INSTITUTIONAL';

    /**
     * @var list<string>
     */
    private const ALLOWED_STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_REGISTERED,
        self::STATUS_IN_REVIEW,
        self::STATUS_VALIDATED,
        self::STATUS_REJECTED,
        self::STATUS_ARCHIVED,
    ];

    /**
     * @var list<string>
     */
    private const ALLOWED_VISIBILITIES = [
        self::VISIBILITY_PRIVATE,
        self::VISIBILITY_INSTITUTIONAL,
    ];

    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(
        name: 'tenant_id',
        referencedColumnName: 'id',
        nullable: false,
        onDelete: 'RESTRICT'
    )]
    private Tenant $tenant;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(
        name: 'author_user_id',
        referencedColumnName: 'id',
        nullable: false,
        onDelete: 'RESTRICT'
    )]
    private User $author;

    #[ORM\ManyToOne(targetEntity: Campus::class)]
    #[ORM\JoinColumn(
        name: 'campus_id',
        referencedColumnName: 'id',
        nullable: false,
        onDelete: 'RESTRICT'
    )]
    private Campus $campus;

    #[ORM\ManyToOne(targetEntity: AcademicPeriod::class)]
    #[ORM\JoinColumn(
        name: 'academic_period_id',
        referencedColumnName: 'id',
        nullable: false,
        onDelete: 'RESTRICT'
    )]
    private AcademicPeriod $academicPeriod;

    #[ORM\ManyToOne(targetEntity: SubjectArea::class)]
    #[ORM\JoinColumn(
        name: 'area_id',
        referencedColumnName: 'id',
        nullable: false,
        onDelete: 'RESTRICT'
    )]
    private SubjectArea $area;

    /**
     * @var non-empty-string
     */
    #[Assert\NotBlank]
    #[Assert\Length(max: 180)]
    #[ORM\Column(length: 180)]
    private string $title;

    #[ORM\Column(
        type: 'text',
        length: 65535,
        nullable: true
    )]
    private ?string $description;

    #[ORM\Column(
        name: 'evidence_date',
        type: 'date_immutable'
    )]
    private \DateTimeImmutable $evidenceDate;

    #[Assert\Choice(choices: self::ALLOWED_STATUSES)]
    #[ORM\Column(
        length: 30,
        options: ['default' => self::STATUS_REGISTERED]
    )]
    private string $status = self::STATUS_REGISTERED;

    #[Assert\Choice(choices: self::ALLOWED_VISIBILITIES)]
    #[ORM\Column(
        length: 30,
        options: ['default' => self::VISIBILITY_INSTITUTIONAL]
    )]
    private string $visibility = self::VISIBILITY_INSTITUTIONAL;

    #[Assert\Positive]
    #[ORM\Column(
        type: 'smallint',
        options: [
            'unsigned' => true,
            'default' => 1,
        ],
        columnDefinition: 'SMALLINT UNSIGNED NOT NULL DEFAULT 1'
    )]
    private int $version = 1;

    /*
     * El DEFAULT CURRENT_TIMESTAMP se alineará en el Ciclo H.
     */
    #[ORM\Column(
        name: 'created_at',
        type: 'datetime_immutable',
        options: ['default' => 'CURRENT_TIMESTAMP']
    )]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(
        name: 'updated_at',
        type: 'datetime_immutable',
        nullable: true
    )]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct(
        Tenant $tenant,
        User $author,
        Campus $campus,
        AcademicPeriod $academicPeriod,
        SubjectArea $area,
        string $title,
        ?string $description,
        \DateTimeImmutable $evidenceDate
    ) {
        self::assertSameTenant(
            $tenant,
            $author->tenant(),
            'El autor'
        );

        self::assertSameTenant(
            $tenant,
            $campus->tenant(),
            'La sede'
        );

        self::assertSameTenant(
            $tenant,
            $academicPeriod->tenant(),
            'El periodo académico'
        );

        self::assertSameTenant(
            $tenant,
            $area->tenant(),
            'El área'
        );

        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->author = $author;
        $this->campus = $campus;
        $this->academicPeriod = $academicPeriod;
        $this->area = $area;
        $this->title = self::normalizeTitle($title);
        $this->description = self::normalizeDescription(
            $description
        );
        $this->evidenceDate = $evidenceDate;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function tenant(): Tenant
    {
        return $this->tenant;
    }

    public function author(): User
    {
        return $this->author;
    }

    public function campus(): Campus
    {
        return $this->campus;
    }

    public function academicPeriod(): AcademicPeriod
    {
        return $this->academicPeriod;
    }

    public function area(): SubjectArea
    {
        return $this->area;
    }

    /*
     * Adaptadores temporales para consumidores que todavía utilizan UUID.
     */

    public function tenantId(): Uuid
    {
        return $this->tenant->id();
    }

    public function authorUserId(): Uuid
    {
        return $this->author->id();
    }

    public function campusId(): Uuid
    {
        return $this->campus->id();
    }

    public function academicPeriodId(): Uuid
    {
        return $this->academicPeriod->id();
    }

    public function areaId(): Uuid
    {
        return $this->area->id();
    }

    /**
     * @return non-empty-string
     */
    public function title(): string
    {
        return $this->title;
    }

    public function description(): ?string
    {
        return $this->description;
    }

    public function evidenceDate(): \DateTimeImmutable
    {
        return $this->evidenceDate;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function visibility(): string
    {
        return $this->visibility;
    }

    public function version(): int
    {
        return $this->version;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function rename(string $title): void
    {
        $this->title = self::normalizeTitle($title);
        $this->markAsUpdated();
    }

    public function changeDescription(
        ?string $description
    ): void {
        $this->description = self::normalizeDescription(
            $description
        );

        $this->markAsUpdated();
    }

    public function changeEvidenceDate(
        \DateTimeImmutable $evidenceDate
    ): void {
        $this->evidenceDate = $evidenceDate;
        $this->markAsUpdated();
    }

    public function updateContent(
        string $title,
        ?string $description,
        \DateTimeImmutable $evidenceDate
    ): void {
        $normalizedTitle = self::normalizeTitle($title);
        $normalizedDescription = self::normalizeDescription(
            $description
        );

        $sameDate = $this->evidenceDate->format('Y-m-d')
            === $evidenceDate->format('Y-m-d');

        if (
            $this->title === $normalizedTitle
            && $this->description === $normalizedDescription
            && $sameDate
        ) {
            return;
        }

        $this->title = $normalizedTitle;
        $this->description = $normalizedDescription;
        $this->evidenceDate = $evidenceDate;

        $this->markAsUpdated();
    }

    public function register(): void
    {
        $this->changeStatus(self::STATUS_REGISTERED);
    }

    public function submitForReview(): void
    {
        $this->changeStatus(self::STATUS_IN_REVIEW);
    }

    public function validate(): void
    {
        $this->changeStatus(self::STATUS_VALIDATED);
    }

    public function reject(): void
    {
        $this->changeStatus(self::STATUS_REJECTED);
    }

    public function archive(): void
    {
        $this->changeStatus(self::STATUS_ARCHIVED);
    }

    public function returnToDraft(): void
    {
        $this->changeStatus(self::STATUS_DRAFT);
    }

    public function makePrivate(): void
    {
        $this->changeVisibility(
            self::VISIBILITY_PRIVATE
        );
    }

    public function makeInstitutional(): void
    {
        $this->changeVisibility(
            self::VISIBILITY_INSTITUTIONAL
        );
    }

    public function isDraft(): bool
    {
        return self::STATUS_DRAFT === $this->status;
    }

    public function isRegistered(): bool
    {
        return self::STATUS_REGISTERED === $this->status;
    }

    public function isInReview(): bool
    {
        return self::STATUS_IN_REVIEW === $this->status;
    }

    public function isValidated(): bool
    {
        return self::STATUS_VALIDATED === $this->status;
    }

    public function isRejected(): bool
    {
        return self::STATUS_REJECTED === $this->status;
    }

    public function isArchived(): bool
    {
        return self::STATUS_ARCHIVED === $this->status;
    }

    public function isPrivate(): bool
    {
        return self::VISIBILITY_PRIVATE === $this->visibility;
    }

    public function isInstitutional(): bool
    {
        return self::VISIBILITY_INSTITUTIONAL
            === $this->visibility;
    }

    private function changeStatus(string $status): void
    {
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            throw new \InvalidArgumentException(
                'El estado de la evidencia no es válido.'
            );
        }

        if ($this->status === $status) {
            return;
        }

        $this->status = $status;
        $this->markAsUpdated();
    }

    private function changeVisibility(
        string $visibility
    ): void {
        if (
            !in_array(
                $visibility,
                self::ALLOWED_VISIBILITIES,
                true
            )
        ) {
            throw new \InvalidArgumentException(
                'La visibilidad de la evidencia no es válida.'
            );
        }

        if ($this->visibility === $visibility) {
            return;
        }

        $this->visibility = $visibility;
        $this->markAsUpdated();
    }

    private function markAsUpdated(): void
    {
        ++$this->version;
        $this->updatedAt = new \DateTimeImmutable();
    }

    /**
     * @return non-empty-string
     */
    private static function normalizeTitle(
        string $title
    ): string {
        $title = trim($title);

        if ('' === $title) {
            throw new \InvalidArgumentException(
                'El título de la evidencia no puede estar vacío.'
            );
        }

        if (mb_strlen($title) > 180) {
            throw new \InvalidArgumentException(
                'El título de la evidencia no puede superar 180 caracteres.'
            );
        }

        return $title;
    }

    private static function normalizeDescription(
        ?string $description
    ): ?string {
        if (null === $description) {
            return null;
        }

        $description = trim($description);

        return '' === $description
            ? null
            : $description;
    }

    private static function assertSameTenant(
        Tenant $expected,
        Tenant $actual,
        string $subject
    ): void {
        if ($actual->id()->equals($expected->id())) {
            return;
        }

        throw new \InvalidArgumentException(
            sprintf(
                '%s y la evidencia deben pertenecer al mismo tenant.',
                $subject
            )
        );
    }
}
