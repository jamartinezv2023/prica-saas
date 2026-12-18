<?php

declare(strict_types=1);

namespace App\Controller;

use App\Academic\Application\Security\TeacherAssignmentAccessPolicy;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\{AcademicPeriod, Enrollment, TeachingAssignment};
use App\Gid\Application\Service\AcademicCircuit;
use App\Gid\Application\Service\ExperienceOfflineReceiptService;
use App\Gid\Application\Service\ExperienceSupportService;
use App\Gid\Domain\Service\ImprovementPlanPolicy;
use App\Gid\Domain\Service\SignificantExperiencePolicy;
use App\Gid\Domain\Service\TransversalProjectPolicy;
use App\Gid\Infrastructure\Persistence\Doctrine\Entity\GidPedagogicalEntry;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Uid\Uuid;

final class GidModuleController extends AbstractController
{
    #[Route('/gid/module/{category}', name: 'app_gid_module', methods: ['GET','POST'])]
    public function index(string $category, Request $r, EntityManagerInterface $em, TeacherAssignmentAccessPolicy $policy, ExperienceSupportService $supports, ExperienceOfflineReceiptService $offline, CsrfTokenManagerInterface $csrf): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_TEACHER');
        $u = $this->getUser();
        $today = new \DateTimeImmutable('today');
        if (!$u instanceof User || $u->status() !== User::STATUS_ACTIVE || ($r->isMethod('POST') && !$this->isCsrfTokenValid('gid_module_' . $category, $r->request->getString('_token')))) {
            throw $this->createAccessDeniedException();
        }
        $categories = ['INCIDENT' => 'Incidencias','COEXISTENCE' => 'Convivencia escolar','GROUP' => 'Dirección de grupo','CRITICAL' => 'Casos críticos','FAMILY' => 'Comunicación familiar','ANALYTICS' => 'Estadísticas e informes','ACADEMIC' => 'Seguimiento académico','IMPROVEMENT' => 'Mejoramiento','PROJECT' => 'Proyecto transversal','EXPERIENCE' => 'Experiencia significativa','ENVIRONMENT' => 'Actividad ambiental'];
        if (!isset($categories[$category])) {
            throw $this->createNotFoundException();
        }
        $assignments = [];
        foreach ($em->getRepository(TeachingAssignment::class)->findBy(['tenant' => $u->tenant(),'teacher' => $u]) as $candidate) {
            if ($policy->allows($u, $candidate->academicGroup(), $candidate, $today)) {
                $assignments[$candidate->id()->toRfc4122()] = $candidate->academicGroup()->code() . ' · ' . $candidate->subject()->name();
            }
        }
        $id = $r->isMethod('POST') ? $r->request->getString('assignment') : $r->query->getString('assignment');
        if ($id === '' && ($r->isMethod('POST') || $r->query->has('download'))) {
            throw $this->createNotFoundException();
        }
        if ($id === '') {
            $response = $this->render('gid/module.html.twig', ['category' => $category,'label' => $categories[$category],'assignments' => $assignments,'assignment' => '','options' => [],'periods' => [],'history' => [],'records' => [],'fields' => [],'error' => null]);
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->headers->set('Referrer-Policy', 'no-referrer');
            return $response;
        }
        if (!isset($assignments[$id])) {
            throw $this->createNotFoundException();
        }
        if (!Uuid::isValid($id)) {
            throw $this->createNotFoundException();
        }
        $a = $em->find(TeachingAssignment::class, Uuid::fromString($id));
        if (!$a || !$policy->allows($u, $a->academicGroup(), $a, $today)) {
            throw $this->createNotFoundException();
        }
        /** @var list<Enrollment> $es */
        $es = $em->createQueryBuilder()->select('e', 's')->from(Enrollment::class, 'e')->join('e.student', 's')->where('e.tenant=:t AND s.tenant=:t AND e.academicGroup=:g AND e.status=:active AND s.active=true AND e.enrolledOn<=:today')->setParameter('t', $u->tenantId(), 'uuid')->setParameter('g', $a->academicGroup()->id(), 'uuid')->setParameter('active', Enrollment::STATUS_ACTIVE)->setParameter('today', $today, 'date_immutable')->orderBy('s.lastNames', 'ASC')->addOrderBy('s.firstNames', 'ASC')->getQuery()->getResult();
        $options = [];
        foreach ($es as $e) {
            $sid = $e->student()->id()->toRfc4122();
            if (isset($options[$sid])) {
                throw $this->createNotFoundException();
            } $options[$sid] = $e;
        }
        $periods = [];
        foreach ($em->getRepository(AcademicPeriod::class)->findBy(['tenant' => $u->tenant(),'academicYear' => $a->academicGroup()->academicYear()]) as $p) {
            if ($p->isActive() && $p->startsOn() <= $today && $p->endsOn() >= $today) {
                $periods[$p->id()->toRfc4122()] = $p;
            }
        }
        $error = null;
        $fields = match ($category) {
            'INCIDENT' => ['nature' => 'Naturaleza (reconocimiento o incidencia)','facts' => 'Hechos observables','action' => 'Actuación realizada'],
            'COEXISTENCE' => ['classification' => 'Clasificación preliminar (I, II, III o por determinar)','facts' => 'Hechos observables','action' => 'Medidas de protección y remisión'],
            'CRITICAL' => ['facts' => 'Situación observada','action' => 'Medidas inmediatas y remisión'],
            'FAMILY' => ['channel' => 'Canal de comunicación','contact' => 'Vínculo del interlocutor','action' => 'Acuerdos y compromisos'],
            'GROUP' => ['action' => 'Actividad de acompañamiento','indicator' => 'Indicador de seguimiento'],
            'ENVIRONMENT' => ['indicator' => 'Indicador ambiental y unidad','action' => 'Actividad ambiental','result' => 'Resultado observado'],
            'ACADEMIC' => ['objective' => 'Objetivo de aprendizaje','competency' => 'Competencia','criteria' => 'Criterios de evaluación','action' => 'Intervención formativa','result' => 'Resultado observado','feedback' => 'Retroalimentación y próximos pasos'],
            'IMPROVEMENT' => ['objective' => 'Objetivo de aprendizaje','action' => 'Estrategia de mejoramiento','result' => 'Resultado observado o pendiente','diagnosis' => 'Diagnóstico y evidencia inicial','competency' => 'Competencia por fortalecer','criteria' => 'Criterios de éxito','resources' => 'Recursos y apoyos','responsible' => 'Responsables','schedule' => 'Cronograma y fecha de revisión'],
            'PROJECT' => ['objective' => 'Objetivo','action' => 'Actividades y recursos','result' => 'Resultados o resultados esperados','problem' => 'Problema del contexto','justification' => 'Justificación','participants' => 'Actores y responsables','schedule' => 'Cronograma','indicator' => 'Indicadores de impacto','evaluation' => 'Método de evaluación','articulation' => 'Articulación de áreas, competencias y ejes transversales','deliverables' => 'Productos o entregables','evidence' => 'Evidencias previstas u observadas'],
            'EXPERIENCE' => ['context' => 'Contexto y necesidad pedagógica','justification' => 'Fundamentación pedagógica','objective' => 'Objetivo de aprendizaje','participants' => 'Población beneficiaria y responsables','innovation' => 'Innovación metodológica','action' => 'Metodología, actividades y recursos previstos','indicator' => 'Indicadores y criterios de éxito','evaluation' => 'Método de evaluación','implementation' => 'Actividades realizadas y seguimiento','result' => 'Resultados observados e impacto','evidence' => 'Descripción de evidencias de aprendizaje','reflection' => 'Reflexión y lecciones aprendidas','transfer' => 'Transferencia y sostenibilidad'],
            default => ['objective' => 'Objetivo de aprendizaje','action' => 'Estrategia o intervención','result' => 'Resultado observado']
        };
        $sensitive = in_array($category, ['INCIDENT','COEXISTENCE','CRITICAL','FAMILY'], true);
        $db = $em->getConnection();
        $context = ['tenant' => $u->tenantId()->toRfc4122(),'author' => $u->id()->toRfc4122(),'assignment' => $id];
        $circuit = in_array($category, ['ACADEMIC','IMPROVEMENT'], true);
        $evidenceChoices = $circuit ? AcademicCircuit::evidences($em, $u, $a) : [];
        // Online session handshake: no academic content or roster is returned or cached.
        if ($category === 'EXPERIENCE' && $r->isMethod('GET') && $r->query->has('offline_context')) {
            return ExperienceOfflineReceiptService::reply(['protocol' => 'prica-experience-outbox-v1','tenant' => $context['tenant'],'author' => $context['author'],'assignment' => $id,'token' => $csrf->getToken('gid_module_EXPERIENCE')->getValue()]);
        }
        if ($r->isMethod('POST') && $r->request->has('_offline_operation')) {
            if ($category !== 'EXPERIENCE') {
                throw $this->createAccessDeniedException();
            }
            return $offline->execute($db, $context, $r, fn(Request $inner): Response => $this->index($category, $inner, $em, $policy, $supports, $offline, $csrf), self::revision(...));
        }
        // Support routes deliberately reuse the module's authenticated assignment context.
        if ($category === 'EXPERIENCE' && $r->isMethod('GET') && $r->query->has('download')) {
            $recordId = $r->query->getString('record');
            if (!Uuid::isValid($recordId)) {
                throw $this->createNotFoundException();
            }
            $key = $context + ['category' => $category,'record' => $recordId];
            if (!$db->fetchOne('SELECT id FROM gid_work_records WHERE id=:record AND tenant_id=:tenant AND author_id=:author AND assignment_id=:assignment AND category=:category', $key)) {
                throw $this->createNotFoundException();
            }
            return $supports->download($db, $recordId, $r->query->getString('download'));
        }
        if ($category === 'EXPERIENCE' && $r->isMethod('POST') && in_array($r->request->getString('action'), ['attach','remove_support'], true)) {
            $recordId = $r->request->getString('record');
            if (!Uuid::isValid($recordId)) {
                throw $this->createNotFoundException();
            }
            $key = $context + ['category' => $category,'record' => $recordId];
            $result = $db->transactional(function ($db) use ($key, $r, $periods, $options, $supports) {
                $old = $db->fetchAssociative('SELECT * FROM gid_work_records WHERE id=:record AND tenant_id=:tenant AND author_id=:author AND assignment_id=:assignment AND category=:category FOR UPDATE', $key);
                if (!$old) {
                    return 404;
                }
                if (!hash_equals(self::revision($old), $r->request->getString('revision'))) {
                    return 409;
                }
                $details = json_decode($old['details'], true, 512, JSON_THROW_ON_ERROR);
                if (!is_array($details) || !SignificantExperiencePolicy::editable($details) || !isset($periods[$old['period_id']])) {
                    return 422;
                }
                $ids = $db->fetchFirstColumn('SELECT enrollment_id FROM gid_work_participants WHERE record_id=?', [$key['record']]);
                $available = array_map(static fn(Enrollment $e): string => $e->id()->toRfc4122(), $options);
                if (array_diff($ids, $available)) {
                    return 422;
                }
                if ($r->request->getString('action') === 'attach') {
                    $file = $r->files->get('support');
                    $status = $supports->attach($db, $key['record'], $key['author'], $file instanceof UploadedFile ? $file : null);
                } else {
                    $status = $supports->remove($db, $key['record'], $key['author'], $r->request->getString('support_id'));
                }
                if ($status !== 200) {
                    return $status;
                }
                // Invalidate earlier text and support forms; support metadata records its own audit trail.
                $details['_evidence_revision'] = Uuid::v7()->toRfc4122();
                $db->update('gid_work_records', ['details' => json_encode($details, JSON_THROW_ON_ERROR)], ['id' => $key['record'],'tenant_id' => $key['tenant'],'author_id' => $key['author'],'assignment_id' => $key['assignment'],'category' => $key['category']]);
                return 200;
            });
            if ($result === 404) {
                throw $this->createNotFoundException();
            }
            if ($result !== 200) {
                return new Response('No se pudo modificar el soporte. Revise tipo, extensión, tamaño, duplicados, estado y versión del registro.', $result);
            }
            $this->addFlash('success', $r->request->getString('action') === 'attach' ? 'Soporte registrado.' : 'Soporte retirado; se conserva la trazabilidad.');
            return $this->redirectToRoute('app_gid_module', ['category' => $category,'assignment' => $id], 303);
        }
        if ($r->isMethod('POST')) {
            if ($category === 'ANALYTICS' || !in_array($r->request->getString('action'), ['save','update'], true)) {
                throw $this->createAccessDeniedException();
            }
            $p = $periods[$r->request->getString('period')] ?? null;
            $selected = $r->request->all('students');
            $scope = $r->request->getString('scope');
            if (!$p || !in_array($scope, ['individual','selected','group'], true) || ($sensitive && $scope !== 'individual')) {
                return new Response('Contexto no válido.', 422);
            }
            if ($scope === 'group') {
                if (in_array($category, ['ACADEMIC','IMPROVEMENT','PROJECT','EXPERIENCE'], true) && $selected) {
                    return new Response('No seleccione estudiantes para el alcance grupo.', 422);
                } $selected = [];
            } elseif (!$selected || count($selected) > 200 || ($scope === 'individual' && count($selected) !== 1)) {
                return new Response('Seleccione estudiantes válidos.', 422);
            }
            $seen = [];
            foreach ($selected as $sid) {
                if (!is_string($sid) || !isset($options[$sid]) || isset($seen[$sid])) {
                    throw $this->createNotFoundException();
                }$seen[$sid] = true;
            }
            $title = trim($r->request->getString('title'));
            $description = trim($r->request->getString('content'));
            $goal = trim($r->request->getString('goal'));
            if ($title === '' || strlen($title) > 200 || $description === '' || strlen($description) > 9000 || strlen($goal) > 1500) {
                return new Response('Revise título, descripción y seguimiento.', 422);
            }
            if ((preg_match('//u', $title) !== 1 || preg_match('//u', $description) !== 1 || preg_match('//u', $goal) !== 1)) {
                return new Response('Texto no válido.', 422);
            }
            $contentFields = [];
            foreach ($fields as $key => $label) {
                $v = trim($r->request->getString($key === 'action' ? 'strategy' : $key));
                if (($category !== 'EXPERIENCE' && $v === '') || strlen($v) > 2000 || preg_match('//u', $v) !== 1) {
                    return new Response('Complete los campos específicos.', 422);
                }$contentFields[$key] = $v;
            }
            $data = $contentFields;
            $data['_content_format'] = 'prica-rich-v1';
            if ($circuit) {
                $participantIds = array_map(static fn($sid) => $options[$sid]->id()->toRfc4122(), $selected);
                $evidence = $r->request->getString('academic_evidence');
                if ($evidence !== '' && !AcademicCircuit::allowsEvidence($evidenceChoices, $evidence, $p->id()->toRfc4122(), $scope, $participantIds)) {
                    return new Response('Evidencia incompatible con el contexto.', 422);
                }
                $data['academic_evidence'] = $evidence;
                if ($category === 'ACADEMIC') {
                    $alert = $r->request->getString('alert_level');
                    if (!AcademicCircuit::validAlert($alert)) {
                        return new Response('Nivel de alerta inválido.', 422);
                    }
                    $data['alert_level'] = $alert;
                } else {
                    $source = $r->request->getString('academic_source');
                    if ($source !== '' && !AcademicCircuit::allowsSource($db, $context, $source, $p->id()->toRfc4122(), $scope, $participantIds)) {
                        return new Response('Seguimiento de origen incompatible.', 422);
                    }
                    $data['academic_source'] = $source;
                }
            }
            if ($category === 'IMPROVEMENT') {
                $status = $r->request->getString('plan_status');
                $outcome = $r->request->getString('plan_outcome');
                $review = $r->request->getString('review_date');
                $creating = $r->request->getString('action') === 'save';
                if (!ImprovementPlanPolicy::validOutcome($status, $outcome)
                    || !ImprovementPlanPolicy::validReviewDate($review, $p->startsOn(), $p->endsOn(), $today, $creating)
                    || ($creating && !ImprovementPlanPolicy::allowsTransition(null, $status))) {
                    return new Response('Revise el estado, resultado y fecha de revisión del plan.', 422);
                }
                $data['plan_status'] = $status;
                $data['plan_outcome'] = $outcome;
                $data['review_date'] = $review;
                if ($creating) {
                    $data['_history'] = [];
                }
            }
            if ($category === 'PROJECT') {
                $status = $r->request->getString('project_status');
                $progress = $r->request->getString('project_progress');
                $outcome = $r->request->getString('project_outcome');
                $start = $r->request->getString('project_start');
                $end = $r->request->getString('project_end');
                $creating = $r->request->getString('action') === 'save';
                if (!TransversalProjectPolicy::validProgress($status, $progress, $outcome)
                    || !TransversalProjectPolicy::validSchedule($start, $end, $p->startsOn(), $p->endsOn())
                    || ($creating && !TransversalProjectPolicy::allowsTransition(null, $status, '0', $progress))) {
                    return new Response('Revise el cronograma, estado, avance y valoración del proyecto.', 422);
                }
                $data['project_status'] = $status;
                $data['project_progress'] = $progress;
                $data['project_outcome'] = $outcome;
                $data['project_start'] = $start;
                $data['project_end'] = $end;
                if ($creating) {
                    $data['_history'] = [];
                }
            }
            if ($category === 'EXPERIENCE') {
                $status = $r->request->getString('experience_status');
                $outcome = $r->request->getString('experience_outcome');
                $start = $r->request->getString('experience_start');
                $end = $r->request->getString('experience_end');
                $creating = $r->request->getString('action') === 'save';
                if (!SignificantExperiencePolicy::validContent($status, $outcome, $contentFields)
                    || !SignificantExperiencePolicy::validSchedule($start, $end, $p->startsOn(), $p->endsOn())
                    || ($creating && !SignificantExperiencePolicy::allowsTransition(null, $status))) {
                    return new Response('Revise el estado, los campos exigidos para la etapa, el cronograma y la valoración.', 422);
                }
                $data['_content_format'] = 'prica-rich-v1';
                $data['experience_status'] = $status;
                $data['experience_outcome'] = $outcome;
                $data['experience_start'] = $start;
                $data['experience_end'] = $end;
                if ($creating) {
                    $data['_history'] = [];
                }
            }
            if ($category === 'COEXISTENCE' && !in_array(($data['classification'] ?? ''), ['I','II','III','POR_DETERMINAR'], true)) {
                return new Response('Clasificación inválida.', 422);
            }
            if ($r->request->getString('action') === 'update') {
                $record = $r->request->getString('record');
                if (!Uuid::isValid($record)) {
                    throw $this->createNotFoundException();
                }
                $key = $context + ['category' => $category,'record' => $record];
                $result = $db->transactional(function ($db) use ($key, $r, $p, $scope, $selected, $options, $title, $description, $goal, $data) {
                    $old = $db->fetchAssociative('SELECT * FROM gid_work_records WHERE id=:record AND tenant_id=:tenant AND author_id=:author AND assignment_id=:assignment AND category=:category FOR UPDATE', $key);
                    if (!$old) {
                        return 404;
                    }
                    if (!hash_equals(self::revision($old), $r->request->getString('revision'))) {
                        return 409;
                    }
                    $ids = $db->fetchFirstColumn('SELECT enrollment_id FROM gid_work_participants WHERE record_id=?', [$key['record']]);
                    $requested = array_map(static fn($sid) => $options[$sid]->id()->toRfc4122(), $selected);
                    sort($ids);
                    sort($requested);
                    if ($ids !== $requested || $old['scope'] !== $scope || $old['period_id'] !== $p->id()->toRfc4122()) {
                        return 422;
                    }
                    $prior = json_decode($old['details'], true, 512, JSON_THROW_ON_ERROR);
                    if (!is_array($prior)) {
                        return 409;
                    }
                    if ($key['category'] === 'IMPROVEMENT') {
                        if (($prior['academic_source'] ?? '') !== '' && ($prior['academic_source'] ?? '') !== ($data['academic_source'] ?? '')) {
                            return 422;
                        }
                        $previous = $prior['plan_status'] ?? ImprovementPlanPolicy::PLANNED;
                        $history = $prior['_history'] ?? [];
                        $next = $data['plan_status'] ?? null;
                        if (!is_string($previous) || !is_string($next) || !ImprovementPlanPolicy::allowsTransition($previous, $next)) {
                            return 422;
                        }
                        if (!is_array($history) || !array_is_list($history) || count($history) >= ImprovementPlanPolicy::MAX_REVISIONS) {
                            return 409;
                        }
                        unset($prior['_history']);
                        $history[] = ['superseded_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),'title' => $old['title'],'description' => $old['description'],'goal' => $old['goal'],'details' => $prior];
                        $data['_history'] = $history;
                    }
                    if ($key['category'] === 'PROJECT') {
                        $previous = $prior['project_status'] ?? TransversalProjectPolicy::PLANNED;
                        $oldProgress = $prior['project_progress'] ?? '0';
                        $history = $prior['_history'] ?? [];
                        $next = $data['project_status'] ?? null;
                        $newProgress = $data['project_progress'] ?? null;
                        if (!is_string($previous) || !is_string($oldProgress) || !is_string($next) || !is_string($newProgress)
                            || !TransversalProjectPolicy::allowsTransition($previous, $next, $oldProgress, $newProgress)) {
                            return 422;
                        }
                        if (!is_array($history) || !array_is_list($history) || count($history) >= TransversalProjectPolicy::MAX_REVISIONS) {
                            return 409;
                        }
                        unset($prior['_history']);
                        $history[] = ['superseded_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),'title' => $old['title'],'description' => $old['description'],'goal' => $old['goal'],'details' => $prior];
                        $data['_history'] = $history;
                    }
                    if ($key['category'] === 'EXPERIENCE') {
                        $previous = $prior['experience_status'] ?? SignificantExperiencePolicy::PLANNED;
                        $history = $prior['_history'] ?? [];
                        $next = $data['experience_status'] ?? null;
                        if (!is_string($previous) || !is_string($next) || !SignificantExperiencePolicy::allowsTransition($previous, $next)) {
                            return 422;
                        }
                        if (!is_array($history) || !array_is_list($history) || count($history) >= SignificantExperiencePolicy::MAX_REVISIONS) {
                            return 409;
                        }
                        unset($prior['_history']);
                        $history[] = ['superseded_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),'title' => $old['title'],'description' => $old['description'],'goal' => $old['goal'],'details' => $prior,'author_id' => $key['author']];
                        $data['_history'] = $history;
                    }
                    if (!in_array($key['category'], ['IMPROVEMENT','PROJECT','EXPERIENCE'], true)) {
                        $history = $prior['_history'] ?? [];
                        if (!is_array($history) || !array_is_list($history) || count($history) >= 30) {
                            return 409;
                        }
                        unset($prior['_history']);
                        $history[] = ['superseded_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),'title' => $old['title'],'description' => $old['description'],'goal' => $old['goal'],'details' => $prior];
                        $data['_history'] = $history;
                    }
                    $data = array_replace($prior, $data);
                    $db->update('gid_work_records', ['title' => $title,'description' => $description,'goal' => $goal,'details' => json_encode($data, JSON_THROW_ON_ERROR)], ['id' => $key['record'],'tenant_id' => $key['tenant'],'author_id' => $key['author'],'assignment_id' => $key['assignment'],'category' => $key['category']]);
                    return 200;
                });
                if ($result === 404) {
                    throw $this->createNotFoundException();
                }
                if ($result !== 200) {
                    return new Response('No se pudo actualizar: contexto modificado o edición concurrente. Recargue el registro.', $result);
                }
                $this->addFlash('success', 'Actuación actualizada.');
                return $this->redirectToRoute('app_gid_module', ['category' => $category,'assignment' => $id], 303);
            }
            $internalId = $r->attributes->get('_prica_offline_new_id');
            $record = $category === 'EXPERIENCE' && is_string($internalId) && Uuid::isValid($internalId) ? $internalId : Uuid::v7()->toRfc4122();
            $db->transactional(function ($db) use ($record, $context, $category, $p, $scope, $title, $description, $goal, $data, $selected, $options) {
                $db->insert('gid_work_records', ['id' => $record,'tenant_id' => $context['tenant'],'author_id' => $context['author'],'assignment_id' => $context['assignment'],'period_id' => $p->id()->toRfc4122(),'category' => $category,'scope' => $scope,'title' => $title,'description' => $description,'goal' => $goal,'details' => json_encode($data, JSON_THROW_ON_ERROR),'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s')]);
                foreach ($selected as $sid) {
                    $db->insert('gid_work_participants', ['record_id' => $record,'enrollment_id' => $options[$sid]->id()->toRfc4122()]);
                }
            });
            $this->addFlash('success', 'Actuación registrada.');
            return $this->redirectToRoute('app_gid_module', ['category' => $category,'assignment' => $id], 303);
        }
        $records = $category === 'ANALYTICS' ? $db->fetchAllAssociative('SELECT category,scope,COUNT(*) AS total FROM gid_work_records WHERE tenant_id=:tenant AND author_id=:author AND assignment_id=:assignment GROUP BY category,scope', $context) : $db->fetchAllAssociative('SELECT id,title,description,goal,details,scope,created_at,period_id FROM gid_work_records WHERE tenant_id=:tenant AND author_id=:author AND assignment_id=:assignment AND category=:category ORDER BY created_at DESC LIMIT 100', $context + ['category' => $category]);
        $focus = $r->query->getString('focus');
        if ($circuit && $focus !== '' && !in_array($focus, array_column($records, 'id'), true)) {
            $row = $db->fetchAssociative('SELECT id,title,description,goal,details,scope,created_at,period_id FROM gid_work_records WHERE id=:record AND tenant_id=:tenant AND author_id=:author AND assignment_id=:assignment AND category=:category', $context + ['category' => $category,'record' => $focus]);
            if (!$row) {
                throw $this->createNotFoundException();
            }
            array_unshift($records, $row);
        }
        $edit = $r->query->getString('edit');
        $editable = false;
        if ($category !== 'ANALYTICS') {
            foreach ($records as &$record) {
                $record['revision'] = self::revision($record);
                $record['student_ids'] = [];
                $record['details'] = json_decode($record['details'], true, 512, JSON_THROW_ON_ERROR);
                $record['participants'] = [];
                $participantIds = $db->fetchFirstColumn('SELECT enrollment_id FROM gid_work_participants WHERE record_id=?', [$record['id']]);
                foreach ($participantIds as $eid) {
                    foreach ($options as $e) {
                        if ($e->id()->toRfc4122() === $eid) {
                            $record['participants'][] = $e->student()->fullName();
                            $record['student_ids'][] = $e->student()->id()->toRfc4122();
                        }
                    }
                }
                $record['participant_count'] = count($participantIds);
                if ($circuit) {
                    $record['academic_evidence_valid'] = AcademicCircuit::allowsEvidence($evidenceChoices, (string) ($record['details']['academic_evidence'] ?? ''), $record['period_id'], $record['scope'], $participantIds);
                }
                $record['can_edit'] = isset($periods[$record['period_id']]) && count($record['student_ids']) === count($participantIds);
                if ($category === 'IMPROVEMENT') {
                    $record['can_edit'] = $record['can_edit'] && ($record['details']['plan_status'] ?? ImprovementPlanPolicy::PLANNED) !== ImprovementPlanPolicy::COMPLETED
                      && count($record['details']['_history'] ?? []) < ImprovementPlanPolicy::MAX_REVISIONS;
                }
                if ($category === 'PROJECT') {
                    $record['can_edit'] = $record['can_edit'] && ($record['details']['project_status'] ?? TransversalProjectPolicy::PLANNED) !== TransversalProjectPolicy::COMPLETED
                      && count($record['details']['_history'] ?? []) < TransversalProjectPolicy::MAX_REVISIONS;
                }
                if ($category === 'EXPERIENCE') {
                    $record['can_edit'] = $record['can_edit'] && is_array($record['details']) && SignificantExperiencePolicy::editable($record['details']);
                    $record['supports'] = $supports->listForRecord($db, (string) $record['id']);
                }
                if (!in_array($category, ['IMPROVEMENT','PROJECT','EXPERIENCE'], true)) {
                    $versions = $record['details']['_history'] ?? [];
                    $record['can_edit'] = $record['can_edit'] && is_array($versions) && count($versions) < 30;
                }
                if ($record['id'] === $edit && $record['can_edit']) {
                    $editable = true;
                }
            }
        }unset($record);
        if ($edit !== '' && !$editable) {
            throw $this->createNotFoundException();
        }
        $history = [];
        if ($options && in_array($category, ['ACADEMIC','IMPROVEMENT','PROJECT','EXPERIENCE','ENVIRONMENT'], true)) {
            $history = $em->createQueryBuilder()->select('x.content AS content', 'x.createdAt AS createdAt', 's.firstNames AS firstNames', 's.lastNames AS lastNames')->from(GidPedagogicalEntry::class, 'x')->join('x.enrollment', 'e')->join('e.student', 's')->where('x.assignment=:a AND x.author=:u AND e.tenant=:t AND s.tenant=:t AND e.academicGroup=:g AND e.status=:active AND s.active=true AND e.enrolledOn<=:today AND x.kind=:kind AND x.content LIKE :prefix')->setParameter('a', $a->id(), 'uuid')->setParameter('u', $u->id(), 'uuid')->setParameter('t', $u->tenantId(), 'uuid')->setParameter('g', $a->academicGroup()->id(), 'uuid')->setParameter('active', Enrollment::STATUS_ACTIVE)->setParameter('today', $today, 'date_immutable')->setParameter('kind', 'ASSESSMENT')->setParameter('prefix', '[' . $categories[$category] . '] %')->orderBy('x.createdAt', 'DESC')->setMaxResults(100)->getQuery()->getResult();
        }
        $academicSources = [];
        $linkedPlans = [];
        $sourceContext = null;
        if ($circuit) {
            foreach (AcademicCircuit::records($db, $context) as $entry) {
                $details = json_decode($entry['details'], true, 512, JSON_THROW_ON_ERROR);
                if ($entry['category'] === 'ACADEMIC') {
                    $academicSources[$entry['id']] = $entry['title'];
                    if ($category === 'IMPROVEMENT' && $entry['id'] === $r->query->getString('source') && isset($periods[$entry['period_id']])) {
                        $ids = AcademicCircuit::participants($db, $entry['id']);
                        $students = [];
                        foreach ($options as $sid => $enrollment) {
                            if (in_array($enrollment->id()->toRfc4122(), $ids, true)) {
                                $students[] = $sid;
                            }
                        }
                        if (count($students) === count($ids)) {
                            $sourceContext = ['period_id' => $entry['period_id'],'scope' => $entry['scope'],'student_ids' => $students,'id' => $entry['id']];
                        }
                    }
                } elseif (!empty($details['academic_source'])) {
                    $linkedPlans[$details['academic_source']][] = ['id' => $entry['id'],'title' => $entry['title']];
                }
            }
        }
        $response = $this->render('gid/module.html.twig', ['source_context' => $sourceContext,'academic_sources' => $academicSources,'linked_plans' => $linkedPlans,'evidence_choices' => $evidenceChoices,'category' => $category,'label' => $categories[$category],'assignments' => $assignments,'assignment' => $id,'group' => $a->academicGroup()->code(),'options' => $options,'periods' => $periods,'history' => $history,'records' => $records,'fields' => $fields,'sensitive' => $sensitive,'error' => $error,'edit' => $edit,'offline_context' => $context]);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        return $response;
    }
    /** @param array<string, mixed> $row */
    private static function revision(array $row): string
    {
        $ordered = [];
        foreach (['id','title','description','goal','details','scope','created_at','period_id'] as $key) {
            $ordered[$key] = $row[$key] ?? null;
        }
        return hash('sha256', json_encode($ordered, JSON_THROW_ON_ERROR));
    }
}
