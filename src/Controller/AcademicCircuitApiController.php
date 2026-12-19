<?php

declare(strict_types=1);

namespace App\Controller;

use App\Academic\Application\Security\TeacherAssignmentAccessPolicy;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\TeachingAssignment;
use App\Gid\Application\Service\AcademicCircuit;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

final class AcademicCircuitApiController extends AbstractController
{
    #[Route('/api/v1/academic-circuit/{assignment}', name: 'api_academic_circuit', methods: ['GET'])]
    public function index(
        string $assignment,
        Request $request,
        EntityManagerInterface $em,
        TeacherAssignmentAccessPolicy $policy,
    ): JsonResponse {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_TEACHER');
        $user = $this->getUser();
        if (!$user instanceof User || $user->status() !== User::STATUS_ACTIVE) {
            throw $this->createAccessDeniedException();
        }
        $a = Uuid::isValid($assignment) ? $em->find(TeachingAssignment::class, Uuid::fromString($assignment)) : null;
        if (!$a instanceof TeachingAssignment || !$policy->allows($user, $a->academicGroup(), $a, new \DateTimeImmutable('today'))) {
            return $this->privateJson(['error' => 'not_found'], 404);
        }
        $context = ['tenant' => $user->tenantId()->toRfc4122(),'author' => $user->id()->toRfc4122(),'assignment' => $assignment];
        $page = $request->query->getInt('page', 1);
        if ($page < 1 || $page > 10000) {
            return $this->privateJson(['error' => 'invalid_page'], 422);
        }
        $rows = AcademicCircuit::records($em->getConnection(), $context);
        $wanted = $request->query->getString('record');
        if ($wanted !== '') {
            foreach ($rows as $row) {
                if ($row['id'] === $wanted) {
                    return $this->privateJson($this->resource($assignment, $row));
                }
            }
            return $this->privateJson(['error' => 'not_found'], 404);
        }
        $links = ['self' => ['href' => $this->generateUrl('api_academic_circuit', ['assignment' => $assignment,'page' => $page])]];
        if ($page > 1) {
            $links['prev'] = ['href' => $this->generateUrl('api_academic_circuit', ['assignment' => $assignment,'page' => $page - 1])];
        }
        if (count($rows) > $page * 50) {
            $links['next'] = ['href' => $this->generateUrl('api_academic_circuit', ['assignment' => $assignment,'page' => $page + 1])];
        }
        return $this->privateJson([
            'items' => array_map(fn(array $row): array => $this->resource($assignment, $row), array_slice($rows, ($page - 1) * 50, 50)),
            '_links' => $links,
        ]);
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function resource(string $assignment, array $row): array
    {
        $id = (string) $row['id'];
        $category = (string) $row['category'];
        $details = json_decode((string) $row['details'], true, 512, JSON_THROW_ON_ERROR);
        $links = [
            'self' => ['href' => $this->generateUrl('api_academic_circuit', ['assignment' => $assignment,'record' => $id])],
            'collection' => ['href' => $this->generateUrl('api_academic_circuit', ['assignment' => $assignment])],
            'consult' => ['href' => $this->generateUrl('app_gid_module', ['category' => $category,'assignment' => $assignment,'focus' => $id]) . '#record-' . $id],
        ];
        return [
            'id' => $id, 'category' => $category, 'scope' => $row['scope'], 'periodId' => $row['period_id'],
            'title' => $row['title'], 'createdAt' => $row['created_at'],
            'alert' => $category === 'ACADEMIC' ? ($details['alert_level'] ?? null) : null,
            'status' => $category === 'IMPROVEMENT' ? ($details['plan_status'] ?? null) : null,
            '_links' => $links,
        ];
    }

    /** @param array<string,mixed> $data */
    private function privateJson(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status, ['Content-Type' => 'application/hal+json; charset=UTF-8', 'Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);
    }
}
