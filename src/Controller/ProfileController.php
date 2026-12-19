<?php

declare(strict_types=1);

namespace App\Controller;

use App\Identity\Application\Security\PasswordPolicy;
use App\Identity\Domain\ValueObject\PersonDocumentType;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\Person;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

final class ProfileController extends AbstractController
{
    #[Route('/profile', name: 'app_profile', methods: ['GET'])]
    public function profile(): Response
    {
        return $this->render(
            'profile/index.html.twig',
            [
                'user' => $this->authenticatedUser(),
                'documentTypeChoices' => PersonDocumentType::choices(),
                'defaultDocumentType' => PersonDocumentType::default()->value,
            ]
        );
    }

    #[Route('/profile', name: 'app_profile_update', methods: ['POST'])]
    public function update(
        Request $request,
        EntityManagerInterface $entityManager
    ): RedirectResponse {
        $user = $this->authenticatedUser();

        if (!$this->isCsrfTokenValid(
            'profile_update',
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }

        $person = $user->person();

        if (!$person instanceof Person) {
            throw $this->createAccessDeniedException(
                'La cuenta no tiene un perfil personal asociado.'
            );
        }

        try {
            $person->rename(
                (string) $request->request->get('first_names'),
                (string) $request->request->get('last_names')
            );

            $documentType = $this->nullable(
                $request->request->get('document_type')
            );
            $documentNumber = $this->nullable(
                $request->request->get('document_number')
            );

            /*
             * CC is the presentation default for an unset profile.
             * A document type must not be persisted without a number.
             */
            if (
                null === $documentNumber
                && PersonDocumentType::default()->value === $documentType
                && null === $person->documentType()
            ) {
                $documentType = null;
            }

            if (
                (null === $documentType) !==
                (null === $documentNumber)
            ) {
                throw new \InvalidArgumentException(
                    'Tipo y número de documento deben diligenciarse conjuntamente.'
                );
            }

            if (
                null !== $documentType
                && null === PersonDocumentType::tryFrom(
                    strtoupper($documentType)
                )
            ) {
                throw new \InvalidArgumentException(
                    'El tipo de documento seleccionado no es válido.'
                );
            }

            $person->changeDocument($documentType, $documentNumber);
            $person->changeContact(
                $this->nullable($request->request->get('personal_email')),
                $this->nullable($request->request->get('phone'))
            );

            $entityManager->flush();

            $this->addFlash(
                'success',
                'Sus datos personales fueron actualizados.'
            );
        } catch (\InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_profile');
    }

    #[Route(
        '/profile/password',
        name: 'app_profile_password',
        methods: ['GET']
    )]
    public function password(): Response
    {
        return $this->render(
            'profile/password.html.twig',
            ['user' => $this->authenticatedUser()]
        );
    }

    #[Route(
        '/profile/password',
        name: 'app_profile_password_update',
        methods: ['POST']
    )]
    public function updatePassword(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        PasswordPolicy $passwordPolicy,
        EntityManagerInterface $entityManager
    ): RedirectResponse {
        $user = $this->authenticatedUser();

        if (!$this->isCsrfTokenValid(
            'profile_password_update',
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }

        $currentPassword = (string) $request->request->get(
            'current_password'
        );
        $newPassword = (string) $request->request->get('new_password');
        $confirmation = (string) $request->request->get(
            'new_password_confirmation'
        );

        if (!$passwordHasher->isPasswordValid($user, $currentPassword)) {
            $this->addFlash(
                'error',
                'La contraseña actual no es válida.'
            );

            return $this->redirectToRoute('app_profile_password');
        }

        if (!hash_equals($newPassword, $confirmation)) {
            $this->addFlash(
                'error',
                'La nueva contraseña y su confirmación no coinciden.'
            );

            return $this->redirectToRoute('app_profile_password');
        }

        $violations = $passwordPolicy->violations(
            $newPassword,
            $user->getUserIdentifier()
        );

        if ([] !== $violations) {
            foreach ($violations as $violation) {
                $this->addFlash('error', $violation);
            }

            return $this->redirectToRoute('app_profile_password');
        }

        $hash = $passwordHasher->hashPassword($user, $newPassword);
        $user->changePasswordHash($hash, false);
        $entityManager->flush();

        $this->addFlash(
            'success',
            'Su contraseña fue actualizada correctamente.'
        );

        return $this->redirectToRoute('app_profile');
    }

    private function authenticatedUser(): User
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException(
                'Usuario institucional autenticado inválido.'
            );
        }

        return $user;
    }

    private function nullable(mixed $value): ?string
    {
        $value = trim((string) $value);

        return '' === $value ? null : $value;
    }
}
