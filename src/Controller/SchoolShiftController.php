<?php

declare(strict_types=1);

namespace App\Controller;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGroup;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\SchoolShift;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Campus;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

#[Route('/school-shifts')]
final class SchoolShiftController extends AbstractController
{
    #[Route('', name: 'app_school_shifts', methods: ['GET'])]
    public function index(EntityManagerInterface $em): Response
    {
        $tenant = $this->user()->tenant();
        $campuses = $em->getRepository(Campus::class)->findBy(['tenant' => $tenant,'active' => true], ['name' => 'ASC']);
        $shifts = $em->getRepository(SchoolShift::class)->findBy(['tenant' => $tenant], ['name' => 'ASC']);
        $counts = [];
        foreach ($shifts as $shift) {
            $counts[(string) $shift->id()] = $em->getRepository(AcademicGroup::class)
                ->count(['tenant' => $tenant,'schoolShift' => $shift]);
        }
        return $this->render('school_shift/index.html.twig', [
            'campuses' => $campuses,'shifts' => $shifts,'groupCounts' => $counts,'presets' => $this->presets(),
        ]);
    }

    #[Route('', name: 'app_school_shift_create', methods: ['POST'])]
    public function create(Request $r, EntityManagerInterface $em): Response
    {
        $tenant = $this->user()->tenant();
        if (!$this->isCsrfTokenValid('school_shift_create', (string) $r->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }
        try {
            $campus = $this->campus($em, $tenant, trim((string) $r->request->get('campus_id')));
            [$code,$name] = $this->codeName($r);
            $shift = new SchoolShift(
                $tenant,
                $campus,
                $code,
                $name,
                $this->time($r->request->get('starts_at')),
                $this->time($r->request->get('ends_at'))
            );
            if (!$r->request->has('active')) {
                $shift->deactivate();
            }
            $em->persist($shift);
            $em->flush();
            $this->addFlash('success', 'La jornada fue creada.');
        } catch (\InvalidArgumentException|UniqueConstraintViolationException $e) {
            $this->addFlash('error', $e instanceof UniqueConstraintViolationException
                ? 'Ya existe una jornada con ese código en la sede seleccionada.' : $e->getMessage());
        }
        return $this->redirectToRoute('app_school_shifts');
    }

    #[Route('/{id}/edit', name: 'app_school_shift_edit', methods: ['GET'])]
    public function edit(string $id, EntityManagerInterface $em): Response
    {
        return $this->render('school_shift/edit.html.twig', [
            'shift' => $this->shift($em, $this->user()->tenant(), $id),
        ]);
    }

    #[Route('/{id}', name: 'app_school_shift_update', methods: ['POST'])]
    public function update(string $id, Request $r, EntityManagerInterface $em): Response
    {
        $shift = $this->shift($em, $this->user()->tenant(), $id);
        if (!$this->isCsrfTokenValid('school_shift_update_' . $shift->id(), (string) $r->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }
        try {
            $shift->changeCode(trim((string) $r->request->get('code')));
            $shift->rename(trim((string) $r->request->get('name')));
            $shift->changeTimes($this->time($r->request->get('starts_at')), $this->time($r->request->get('ends_at')));
            $r->request->has('active') ? $shift->activate() : $shift->deactivate();
            $em->flush();
            $this->addFlash('success', 'La jornada fue actualizada.');
            return $this->redirectToRoute('app_school_shifts');
        } catch (\InvalidArgumentException|UniqueConstraintViolationException $e) {
            $this->addFlash('error', $e instanceof UniqueConstraintViolationException
                ? 'Ya existe una jornada con ese código en esta sede.' : $e->getMessage());
            return $this->render('school_shift/edit.html.twig', ['shift' => $shift], new Response(status: 422));
        }
    }

    #[Route('/{id}/delete', name: 'app_school_shift_delete', methods: ['POST'])]
    public function delete(string $id, Request $r, EntityManagerInterface $em): Response
    {
        $tenant = $this->user()->tenant();
        $shift = $this->shift($em, $tenant, $id);
        if (!$this->isCsrfTokenValid('school_shift_delete_' . $shift->id(), (string) $r->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }
        if ($em->getRepository(AcademicGroup::class)->count(['tenant' => $tenant,'schoolShift' => $shift]) > 0) {
            $this->addFlash('error', 'No se puede eliminar una jornada con grupos asociados; desactívela.');
            return $this->redirectToRoute('app_school_shifts');
        }
        $em->remove($shift);
        $em->flush();
        $this->addFlash('success', 'La jornada fue eliminada.');
        return $this->redirectToRoute('app_school_shifts');
    }

    private function user(): User
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }
        return $user;
    }

    private function campus(EntityManagerInterface $em, Tenant $tenant, string $id): Campus
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            throw new \InvalidArgumentException('Seleccione una sede válida.');
        }
        $campus = $em->getRepository(Campus::class)->find($uuid);
        if (!$campus instanceof Campus || !$campus->tenant()->id()->equals($tenant->id()) || !$campus->isActive()) {
            throw new \InvalidArgumentException('La sede seleccionada no es válida o no está activa.');
        }
        return $campus;
    }

    private function shift(EntityManagerInterface $em, Tenant $tenant, string $id): SchoolShift
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            throw $this->createNotFoundException('Jornada no encontrada.');
        }
        $shift = $em->getRepository(SchoolShift::class)->find($uuid);
        if (!$shift instanceof SchoolShift || !$shift->tenant()->id()->equals($tenant->id())) {
            throw $this->createNotFoundException('Jornada no encontrada.');
        }
        return $shift;
    }

    /** @return array{0: string, 1: string} */
    private function codeName(Request $r): array
    {
        $preset = trim((string) $r->request->get('preset', 'CUSTOM'));
        foreach ($this->presets() as $p) {
            if ($p['value'] === $preset && $preset !== 'CUSTOM') {
                return [$p['code'],$p['name']];
            }
        }
        $code = trim((string) $r->request->get('code'));
        $name = trim((string) $r->request->get('name'));
        if ($code === '' || $name === '') {
            throw new \InvalidArgumentException('Para una jornada personalizada indique código y nombre.');
        }
        return [$code,$name];
    }

    /** @return list<array{value: string, code: string, name: string}> */
    private function presets(): array
    {
        return [
            ['value' => 'MANANA','code' => 'MANANA','name' => 'Jornada Mañana'],
            ['value' => 'TARDE','code' => 'TARDE','name' => 'Jornada Tarde'],
            ['value' => 'NOCTURNA','code' => 'NOCTURNA','name' => 'Jornada Nocturna'],
            ['value' => 'UNICA','code' => 'UNICA','name' => 'Jornada Única'],
            ['value' => 'SABATINA','code' => 'SABATINA','name' => 'Jornada Sabatina'],
            ['value' => 'CUSTOM','code' => '','name' => 'Otra / personalizada'],
        ];
    }

    private function time(mixed $value): ?\DateTimeImmutable
    {
        $v = trim((string) $value);
        if ($v === '') {
            return null;
        }
        $t = \DateTimeImmutable::createFromFormat('!H:i', $v);
        if (!$t instanceof \DateTimeImmutable || $t->format('H:i') !== $v) {
            throw new \InvalidArgumentException('La hora debe tener formato HH:mm.');
        }
        return $t;
    }
}
