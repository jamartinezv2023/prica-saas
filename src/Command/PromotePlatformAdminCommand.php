<?php

declare(strict_types=1);

namespace App\Command;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\Role;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\UserRole;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:identity:promote-platform-admin', description: 'Promueve un usuario ACTIVE existente a SUPER_ADMIN de PRICA.')]
final class PromotePlatformAdminCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
        parent::__construct();
    }
    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED);
    }
    protected function execute(InputInterface $in, OutputInterface $out): int
    {
        $email = mb_strtolower(trim((string) $in->getArgument('email')));
        if (false === filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return Command::INVALID;
        }
        $users = $this->em->getRepository(User::class)->findBy(['email' => $email]);
        if (1 !== count($users) || User::STATUS_ACTIVE !== $users[0]->status()) {
            $out->writeln('<error>Se requiere exactamente un usuario ACTIVE.</error>');
            return Command::FAILURE;
        }
        $u = $users[0];
        $role = $this->em->getRepository(Role::class)->findOneBy(['code' => 'SUPER_ADMIN','system' => true]);
        if (!$role instanceof Role) {
            $role = Role::system('SUPER_ADMIN', 'Superadministrador de plataforma PRICA');
            $this->em->persist($role);
        }
        if (null === $this->em->getRepository(UserRole::class)->findOneBy(['user' => $u,'role' => $role])) {
            $this->em->persist(new UserRole($u->tenant(), $u, $role));
        }
        $this->em->flush();
        $out->writeln('<info>ROLE_SUPER_ADMIN asignado.</info>');
        $out->writeln('PLATFORM_ACCESS=/platform');
        return Command::SUCCESS;
    }
}
