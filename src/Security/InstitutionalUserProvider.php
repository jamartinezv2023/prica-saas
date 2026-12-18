<?php

declare(strict_types=1);

namespace App\Security;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/** @implements UserProviderInterface<User> */
final class InstitutionalUserProvider implements UserProviderInterface
{

    public function __construct(
        private readonly EntityManagerInterface $entityManager
    ) {}

    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        $identifier = mb_strtolower(trim($identifier));

        if ('' === $identifier) {
            throw $this->notFound($identifier);
        }

        if (!filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            throw $this->notFound($identifier);
        }
        $matches = $this->entityManager->getRepository(User::class)
            ->findBy(['email' => $identifier], null, 2);
        $user = count($matches) === 1 ? $matches[0] : null;

        if (!$user instanceof User) {
            throw $this->notFound($identifier);
        }

        if (User::STATUS_ACTIVE !== $user->status()) {
            throw $this->notFound($identifier);
        }

        return $user;
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(
                sprintf('Unsupported user class: %s', $user::class)
            );
        }

        $refreshed = $this->entityManager
            ->getRepository(User::class)
            ->find($user->id());

        if (!$refreshed instanceof User || $refreshed->status() !== User::STATUS_ACTIVE) {
            throw $this->notFound($user->getUserIdentifier());
        }

        return $refreshed;
    }

    public function supportsClass(string $class): bool
    {
        return User::class === $class || is_subclass_of($class, User::class);
    }

    private function notFound(string $identifier): UserNotFoundException
    {
        $exception = new UserNotFoundException();
        $exception->setUserIdentifier($identifier);

        return $exception;
    }
}
