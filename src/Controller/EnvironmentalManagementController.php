<?php

declare(strict_types=1);

namespace App\Controller;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGroup;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Student;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Subject;
use App\Evidence\Infrastructure\Persistence\Doctrine\Entity\Evidence;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tracking\Application\Command\RegisterTrackingRecord;
use App\Tracking\Application\Command\RegisterTrackingRecordHandler;
use App\Tracking\Application\Query\EnvironmentalTrackingCriteria;
use App\Tracking\Application\Query\EnvironmentalTrackingQuery;
use App\Tracking\Application\Query\TeacherEnvironmentalContext;
use App\Tracking\Domain\ValueObject\TrackingCategory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * @phpstan-import-type TeacherContext from TeacherEnvironmentalContext
 * @phpstan-import-type TeacherScope from TeacherEnvironmentalContext
 * @phpstan-import-type EvidenceScope from TeacherEnvironmentalContext
 * @phpstan-type EnvironmentalView array{tracking_category:string,students:list<Student>,academic_groups:list<AcademicGroup>,subjects:list<Subject>,evidences:list<Evidence>,academic_scope:TeacherScope,evidence_scope:EvidenceScope}
 */
final class EnvironmentalManagementController extends AbstractController
{
    private const PAGE_SIZE = 25;

    public function __construct(
        private readonly EnvironmentalTrackingQuery $environmentalQuery,
        private readonly TeacherEnvironmentalContext $teachingContext
    ) {}

    #[Route(
        '/environmental-management',
        name: 'app_environmental_management_index',
        methods: ['GET']
    )]
    public function index(
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        $user = $this->authenticatedUser();

        $data = $this->teachingContext->build($entityManager, $user, new \DateTimeImmutable('today'));
        return $this->renderHistory($request, $user, $data);
    }

    /**
     * @param TeacherContext $data
     * @param array<string,string> $submitted
     */
    private function renderHistory(Request $request, User $user, array $data, array $submitted = [], int $status = 200): Response
    {
        $tenant = $user->tenant();
        $viewData = $this->viewData($data);
        try {
            $filters = $this->environmentalFilters($request, $viewData);
            $recordId = trim($request->query->getString('record_id'));
            if ($recordId !== '' && !Uuid::isValid($recordId)) {
                throw new \InvalidArgumentException('Identificador de registro inválido.');
            }
        } catch (\InvalidArgumentException $e) {
            throw $this->createNotFoundException('Filtro fuera del contexto docente.');
        }
        $scope = $data['scope'];
        if ($filters['evidence_id'] !== null) {
            $scope = [];
            // EvidenceAcademicContext has one row per evidence, hence one group/subject.
            foreach ($data['evidenceScope'][$filters['evidence_id']] ?? [] as $g => $subjects) {
                foreach ($subjects as $s => $students) {
                    $scope[$g] = ['subjects' => [$s], 'students' => array_keys($students)];
                }
            }
        }
        $page = max(1, min(1000000, $request->query->getInt('page', 1)));
        $makeCriteria = static fn(int $page): EnvironmentalTrackingCriteria => new EnvironmentalTrackingCriteria(
            tenantId: $tenant->id()->toRfc4122(),
            studentId: $filters['student_id'],
            academicGroupId: $filters['academic_group_id'],
            subjectId: $filters['subject_id'],
            evidenceId: $filters['evidence_id'],
            from: $filters['from'],
            to: $filters['to'],
            limit: self::PAGE_SIZE,
            offset: ($page - 1) * self::PAGE_SIZE,
            scope: $scope,
            recordId: $recordId === '' ? null : $recordId
        );
        $criteria = $makeCriteria($page);
        $total = $this->environmentalQuery->count($criteria);
        $lastPage = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min($page, $lastPage);
        $criteria = $makeCriteria($page);
        $records = $this->environmentalQuery->search($criteria);
        if ($recordId !== '' && !$records) {
            throw $this->createNotFoundException('Registro no disponible en el contexto docente.');
        }
        $visibleEvidence = [];
        foreach ($records as $r) {
            if (isset($data['evidenceScope'][$r->evidenceId][$r->academicGroupId][$r->subjectId][$r->studentId])) {
                $visibleEvidence[$r->id] = true;
            }
        }
        $viewData += [
            'environmental_records' => $records, 'environmental_total' => $total,
            'environmental_page' => $page, 'environmental_last_page' => $lastPage,
            'environmental_page_size' => self::PAGE_SIZE, 'environmental_filters' => $filters,
            'environmental_labels' => $this->environmentalLabels($viewData), 'submitted' => $submitted,
            'visible_evidence' => $visibleEvidence, 'record_id' => $recordId, 'today' => (new \DateTimeImmutable('today'))->format('Y-m-d'),
            'can_read_history' => in_array('ROLE_PEDAGOGICAL_HISTORY_READER', $user->getRoles(), true),
        ];
        $response = $this->render('environmental_management/index.html.twig', $viewData, new Response(status: $status));
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        return $response;
    }

    #[Route(
        '/environmental-management',
        name: 'app_environmental_management_create',
        methods: ['POST']
    )]
    public function create(
        Request $request,
        EntityManagerInterface $entityManager,
        RegisterTrackingRecordHandler $handler
    ): Response {
        $user = $this->authenticatedUser();
        $tenant = $user->tenant();

        if (!$this->isCsrfTokenValid(
            'environmental_management_create',
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException(
                'Token CSRF inválido.'
            );
        }

        $today = new \DateTimeImmutable('today');
        $data = $this->teachingContext->build($entityManager, $user, $today);
        $submitted = [];
        foreach (['academic_group_id','subject_id','student_id','evidence_id','title','content','occurred_at'] as $key) {
            $submitted[$key] = trim($request->request->getString($key));
        }
        try {
            $g = $submitted['academic_group_id'];
            $s = $submitted['subject_id'];
            $i = $submitted['student_id'];
            $e = $submitted['evidence_id'];
            $date = $this->requiredDate($submitted['occurred_at']);
            if (!$this->teachingContext->allowsRegistration($data, $user, $g, $s, $i, $date, $today)) {
                throw new \InvalidArgumentException('Seleccione una matrícula y asignatura autorizadas para la fecha del registro.');
            }
            if ($e !== '' && !isset($data['evidenceScope'][$e][$g][$s][$i])) {
                throw new \InvalidArgumentException('La evidencia no corresponde al contexto académico autorizado.');
            }
            if ($submitted['title'] === '' || mb_strlen($submitted['title']) > 180
                || $submitted['content'] === '' || strlen($submitted['content']) > 60000
                || preg_match('//u', $submitted['title']) !== 1 || preg_match('//u', $submitted['content']) !== 1) {
                throw new \InvalidArgumentException('Título o descripción ambiental inválidos.');
            }
            $id = Uuid::v7()->toRfc4122();
            $handler(new RegisterTrackingRecord(
                id: $id,
                tenantId: $tenant->id()->toRfc4122(),
                studentId: $i,
                authorUserId: $user->id()->toRfc4122(),
                category: TrackingCategory::ENVIRONMENTAL_MANAGEMENT,
                title: $submitted['title'],
                content: $submitted['content'],
                occurredAt: $date,
                createdAt: new \DateTimeImmutable(),
                academicGroupId: $g,
                subjectId: $s,
                evidenceId: $e === '' ? null : $e
            ));
            $this->addFlash('success', 'Registro de gestión ambiental creado correctamente.');
            return $this->redirectToRoute('app_environmental_management_index', [
                'academic_group_id' => $g, 'subject_id' => $s, 'student_id' => $i, 'record_id' => $id,
                '_fragment' => 'tracking-' . $id,
            ]);
        } catch (\InvalidArgumentException $exception) {
            $this->addFlash('danger', $exception->getMessage());
            return $this->renderHistory($request, $user, $data, $submitted, 422);
        }
    }

    /**
     * @param TeacherContext $data
     * @return EnvironmentalView
     */
    private function viewData(array $data): array
    {
        return [
            'tracking_category' => TrackingCategory::ENVIRONMENTAL_MANAGEMENT->value,
            'students' => array_values($data['students']),
            'academic_groups' => array_values($data['groups']),
            'subjects' => array_values($data['subjects']),
            'evidences' => array_values($data['evidences']),
            'academic_scope' => $data['scope'], 'evidence_scope' => $data['evidenceScope'],
        ];
    }

    /** @param array{tracking_category: string, students: list<Student>, academic_groups: list<AcademicGroup>, subjects: list<Subject>, evidences: list<Evidence>} $viewData
     * @return array{student_id: ?string, academic_group_id: ?string, subject_id: ?string, evidence_id: ?string, from: ?\DateTimeImmutable, to: ?\DateTimeImmutable, from_value: string, to_value: string} */
    private function environmentalFilters(
        Request $request,
        array $viewData
    ): array {
        $studentId = $this->allowedFilterId(
            (string) $request->query->get('student_id', ''),
            $viewData['students']
        );

        $groupId = $this->allowedFilterId(
            (string) $request->query->get('academic_group_id', ''),
            $viewData['academic_groups']
        );

        $subjectId = $this->allowedFilterId(
            (string) $request->query->get('subject_id', ''),
            $viewData['subjects']
        );

        $evidenceId = $this->allowedFilterId(
            (string) $request->query->get('evidence_id', ''),
            $viewData['evidences']
        );

        $from = $this->optionalFilterDate(
            (string) $request->query->get('from', ''),
            false
        );

        $to = $this->optionalFilterDate(
            (string) $request->query->get('to', ''),
            true
        );

        if (
            null !== $from
            && null !== $to
            && $from > $to
        ) {
            throw new \InvalidArgumentException(
                'El rango de fechas ambientales no es válido.'
            );
        }

        return [
            'student_id' => $studentId,
            'academic_group_id' => $groupId,
            'subject_id' => $subjectId,
            'evidence_id' => $evidenceId,
            'from' => $from,
            'to' => $to,
            'from_value' => null === $from
                ? ''
                : $from->format('Y-m-d'),
            'to_value' => null === $to
                ? ''
                : $to->format('Y-m-d'),
        ];
    }

    /** @param list<Student|AcademicGroup|Subject|Evidence> $entities */
    private function allowedFilterId(
        string $value,
        array $entities
    ): ?string {
        $value = trim($value);

        if ('' === $value) {
            return null;
        }

        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException(
                'Uno de los filtros contiene un identificador inválido.'
            );
        }

        foreach ($entities as $entity) {
            if (
                $entity->id()->toRfc4122() === $value
            ) {
                return $value;
            }
        }

        throw new \InvalidArgumentException(
            'Uno de los filtros no pertenece al contexto docente.'
        );
    }

    private function optionalFilterDate(
        string $value,
        bool $endOfDay
    ): ?\DateTimeImmutable {
        $value = trim($value);

        if ('' === $value) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $value
        );

        $errors = \DateTimeImmutable::getLastErrors();

        if (
            false === $date
            || $date->format('Y-m-d') !== $value
            || (
                false !== $errors
                && (
                    $errors['warning_count'] > 0
                    || $errors['error_count'] > 0
                )
            )
        ) {
            throw new \InvalidArgumentException(
                'Uno de los filtros de fecha no es válido.'
            );
        }

        return $endOfDay
            ? $date->setTime(23, 59, 59, 999999)
            : $date;
    }

    /** @param array{tracking_category: string, students: list<Student>, academic_groups: list<AcademicGroup>, subjects: list<Subject>, evidences: list<Evidence>} $viewData
     * @return array{students: array<string,string>, groups: array<string,string>, subjects: array<string,string>, evidences: array<string,string>} */
    private function environmentalLabels(array $viewData): array
    {
        $labels = [
            'students' => [],
            'groups' => [],
            'subjects' => [],
            'evidences' => [],
        ];

        foreach ($viewData['students'] as $student) {
            $labels['students'][$student->id()->toRfc4122()] =
                $student->fullName();
        }

        foreach ($viewData['academic_groups'] as $group) {
            $labels['groups'][$group->id()->toRfc4122()] =
                $group->code() . ' - ' . $group->name();
        }

        foreach ($viewData['subjects'] as $subject) {
            $labels['subjects'][$subject->id()->toRfc4122()] =
                $subject->code() . ' - ' . $subject->name();
        }

        foreach ($viewData['evidences'] as $evidence) {
            $labels['evidences'][$evidence->id()->toRfc4122()] =
                $evidence->title();
        }

        return $labels;
    }

    private function requiredDate(
        string $value
    ): \DateTimeImmutable {
        $value = trim($value);

        $date = \DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $value
        );

        $errors = \DateTimeImmutable::getLastErrors();

        if (
            false === $date
            || $date->format('Y-m-d') !== $value
            || (
                false !== $errors
                && (
                    $errors['warning_count'] > 0
                    || $errors['error_count'] > 0
                )
            )
        ) {
            throw new \InvalidArgumentException(
                'La fecha del registro ambiental no es válida.'
            );
        }

        return $date;
    }

    private function authenticatedUser(): User
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $user = $this->getUser();

        if (!$user instanceof User || !in_array('ROLE_TEACHER', $user->getRoles(), true)) {
            throw $this->createAccessDeniedException(
                'Debe iniciar sesión.'
            );
        }

        return $user;
    }
}
