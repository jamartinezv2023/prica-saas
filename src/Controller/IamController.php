<?php

declare(strict_types=1);

namespace App\Controller;

use App\Academic\Application\Security\TeacherAssignmentAccessPolicy;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\TeachingAssignment;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\{Role, User, UserRole};
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

final class IamController extends AbstractController
{
    private const ALLOWED = ['ROLE_USER','ROLE_TEACHER','ROLE_PEDAGOGICAL_HISTORY_READER'];
    private function manageable(User $user): bool
    {
        return !array_diff($user->getRoles(), self::ALLOWED);
    }
    #[Route('/iam/users', name: 'app_iam_users', methods: ['GET','POST'])]
    public function index(Request $request, EntityManagerInterface $em, UserPasswordHasherInterface $hasher, TeacherAssignmentAccessPolicy $policy, LoggerInterface $logger): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        $actor = $this->getUser();
        if (!$actor instanceof User || $actor->status() !== User::STATUS_ACTIVE) {
            throw $this->createAccessDeniedException();
        }
        $tenant = $actor->tenant();
        $repo = $em->getRepository(User::class);
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('iam_users', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }
            $action = $request->request->getString('action');
            $id = $request->request->getString('id');
            $target = null;
            if ($action !== 'create') {
                foreach ($repo->findBy(['tenant' => $tenant]) as $candidate) {
                    if ($candidate->id()->toRfc4122() === $id) {
                        $target = $candidate;
                        break;
                    }
                }
                if (!$target || $target->id()->equals($actor->id()) || !$this->manageable($target)) {
                    throw $this->createAccessDeniedException();
                }
            }
            if (in_array($action, ['create','password'], true)) {
                $password = $request->request->getString('password');
                if (strlen($password) < 16 || strlen($password) > 72) {
                    return new Response('Contrasena: 16 a 72 bytes.', 422);
                }
                if ($action === 'create') {
                    $email = mb_strtolower(trim($request->request->getString('email')));
                    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190 || $repo->findOneBy(['email' => $email])) {
                        return new Response('Correo invalido o no disponible.', 422);
                    }
                    $target = new User($tenant, $email, password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT));
                    $target->activate();
                    $em->persist($target);
                }
                if (!$target instanceof User) {
                    throw $this->createAccessDeniedException();
                }
                $target->changePasswordHash($hasher->hashPassword($target, $password));
            } elseif (!$target instanceof User) {
                throw $this->createAccessDeniedException();
            } elseif ($action === 'activate') {
                $target->activate();
            } elseif ($action === 'deactivate') {
                $target->deactivate();
            } elseif (in_array($action, ['grant','revoke'], true)) {
                $code = $request->request->getString('role');
                if (!in_array($code, array_slice(self::ALLOWED, 1), true)) {
                    throw $this->createAccessDeniedException();
                }
                $existing = [];
                foreach ($target->roleAssignments() as $assignment) {
                    if (in_array($assignment->role()->code(), [$code,substr($code, 5)], true)) {
                        $existing[] = $assignment;
                    }
                }
                if ($action === 'revoke') {
                    foreach ($existing as $assignment) {
                        $target->roleAssignments()->removeElement($assignment);
                        $em->remove($assignment);
                    }
                } elseif (!$existing) {
                    $valid = false;
                    foreach ($em->getRepository(TeachingAssignment::class)->findBy(['tenant' => $tenant,'teacher' => $target,'active' => true]) as $assignment) {
                        if ($policy->hasValidContext($target, $assignment->academicGroup(), $assignment, new \DateTimeImmutable('today'))) {
                            $valid = true;
                            break;
                        }
                    }
                    if (!$valid) {
                        return new Response('Se requiere asignacion docente vigente.', 422);
                    }
                    if ($code === 'ROLE_PEDAGOGICAL_HISTORY_READER' && !in_array('ROLE_TEACHER', $target->getRoles(), true)) {
                        return new Response('Primero debe habilitar el rol docente.', 422);
                    }
                    $role = $em->getRepository(Role::class)->findOneBy(['tenantId' => $tenant->id(),'code' => $code]);
                    if (!$role) {
                        $role = Role::tenant($tenant->id(), $code, $code);
                        $em->persist($role);
                    }
                    $em->persist(new UserRole($tenant, $target, $role));
                }
            } else {
                return new Response('Operacion desconocida.', 400);
            }
            $em->flush();
            $logger->notice('IAM mutation committed', ['actor' => $actor->id()->toRfc4122(),'target' => $target->id()->toRfc4122(),'tenant' => $tenant->id()->toRfc4122(),'action' => $action]);
            $this->addFlash('success', 'Operacion guardada.');
            return $this->redirectToRoute('app_iam_users');
        }
        $q = mb_strtolower(trim($request->query->getString('q')));
        $rows = [];
        foreach ($repo->findBy(['tenant' => $tenant], ['email' => 'ASC']) as $user) {
            if ($q !== '' && !str_contains(mb_strtolower($user->email()), $q)) {
                continue;
            }
            $rows[] = ['id' => $user->id()->toRfc4122(),'email' => $user->email(),'status' => $user->status(),'roles' => $user->getRoles(),'editable' => $this->manageable($user) && !$user->id()->equals($actor->id())];
        }
        $response = $this->render('iam/users.html.twig', ['rows' => $rows,'q' => $q]);
        $response->headers->set('Cache-Control', 'no-store, private');
        return $response;
    }
}
