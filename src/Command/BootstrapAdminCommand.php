<?php

declare(strict_types=1);

namespace App\Command;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\Role;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\UserRole;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:identity:bootstrap-admin',
    description: 'Creates or updates the initial tenant administrator.',
)]
final class BootstrapAdminCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
        parent::__construct();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output,
    ): int {
        if (!$input->isInteractive()) {
            $output->writeln(
                '<error>This command requires interactive mode.</error>',
            );

            return Command::INVALID;
        }

        $helper = new QuestionHelper();

        $slugQuestion = new Question(
            'Tenant slug [prica-mvp]: ',
            'prica-mvp',
        );

        $nameQuestion = new Question(
            'Tenant name [PRICA MVP]: ',
            'PRICA MVP',
        );

        $emailQuestion = new Question(
            'Administrator email: ',
        );

        $emailQuestion->setValidator(
            static function (?string $value): string {
                $email = mb_strtolower(trim((string) $value));

                if (
                    '' === $email
                    || false === filter_var(
                        $email,
                        FILTER_VALIDATE_EMAIL,
                    )
                ) {
                    throw new \RuntimeException(
                        'Enter a valid administrator email.',
                    );
                }

                return $email;
            },
        );

        $passwordQuestion = new Question(
            'Administrator password: ',
        );

        $passwordQuestion->setHidden(true);
        $passwordQuestion->setHiddenFallback(false);

        $passwordQuestion->setValidator(
            static function (?string $value): string {
                $password = (string) $value;

                if (mb_strlen($password) < 12) {
                    throw new \RuntimeException(
                        'The password must contain at least 12 characters.',
                    );
                }

                return $password;
            },
        );

        $confirmQuestion = new Question(
            'Confirm administrator password: ',
        );

        $confirmQuestion->setHidden(true);
        $confirmQuestion->setHiddenFallback(false);

        /** @var string $slug */
        $slug = $helper->ask(
            $input,
            $output,
            $slugQuestion,
        );

        /** @var string $name */
        $name = $helper->ask(
            $input,
            $output,
            $nameQuestion,
        );

        /** @var string $email */
        $email = $helper->ask(
            $input,
            $output,
            $emailQuestion,
        );

        /** @var string $password */
        $password = $helper->ask(
            $input,
            $output,
            $passwordQuestion,
        );

        /** @var string $confirmation */
        $confirmation = $helper->ask(
            $input,
            $output,
            $confirmQuestion,
        );

        if (!hash_equals($password, $confirmation)) {
            $output->writeln(
                '<error>The passwords do not match.</error>',
            );

            return Command::INVALID;
        }

        $slug = mb_strtolower(trim($slug));
        $name = trim($name);

        if ('' === $slug || '' === $name) {
            $output->writeln(
                '<error>Tenant slug and name are required.</error>',
            );

            return Command::INVALID;
        }

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $tenantRepository = $this->entityManager
                ->getRepository(Tenant::class);

            $tenant = $tenantRepository->findOneBy([
                'slug' => $slug,
            ]);

            $tenantCreated = false;

            if (!$tenant instanceof Tenant) {
                $tenant = new Tenant(
                    slug: $slug,
                    name: $name,
                    planCode: 'BASIC',
                );

                $this->entityManager->persist($tenant);
                $tenantCreated = true;
            } elseif ($tenant->name() !== $name) {
                $tenant->rename($name);
            }

            if ('ACTIVE' !== $tenant->status()) {
                $tenant->activate();
            }

            $roleRepository = $this->entityManager
                ->getRepository(Role::class);

            $role = $roleRepository->findOneBy([
                'tenantId' => $tenant->id(),
                'code' => 'ADMIN',
            ]);

            $roleCreated = false;

            if (!$role instanceof Role) {
                $role = Role::tenant(
                    tenantId: $tenant->id(),
                    code: 'ADMIN',
                    name: 'Administrator',
                );

                $this->entityManager->persist($role);
                $roleCreated = true;
            }

            $userRepository = $this->entityManager
                ->getRepository(User::class);

            $user = $userRepository->findOneBy([
                'tenant' => $tenant,
                'email' => $email,
            ]);

            $userCreated = false;

            if (!$user instanceof User) {
                $user = new User(
                    tenant: $tenant,
                    email: $email,
                    passwordHash: bin2hex(random_bytes(32)),
                );

                $this->entityManager->persist($user);
                $userCreated = true;
            }

            $passwordHash = $this->passwordHasher->hashPassword(
                $user,
                $password,
            );

            $user->changePasswordHash(
                passwordHash: $passwordHash,
                requireChange: false,
            );

            $user->activate();

            $assignmentRepository = $this->entityManager
                ->getRepository(UserRole::class);

            $assignment = $assignmentRepository->findOneBy([
                'user' => $user,
                'role' => $role,
            ]);

            $assignmentCreated = false;

            if (!$assignment instanceof UserRole) {
                $assignment = new UserRole(
                    tenant: $tenant,
                    user: $user,
                    role: $role,
                );

                $this->entityManager->persist($assignment);
                $assignmentCreated = true;
            }

            $this->entityManager->flush();
            $connection->commit();

            $output->writeln('');
            $output->writeln(
                '<info>Administrator bootstrap completed.</info>',
            );

            $output->writeln(
                'TENANT_CREATED='
                . ($tenantCreated ? 'True' : 'False'),
            );

            $output->writeln(
                'ROLE_CREATED='
                . ($roleCreated ? 'True' : 'False'),
            );

            $output->writeln(
                'USER_CREATED='
                . ($userCreated ? 'True' : 'False'),
            );

            $output->writeln(
                'ROLE_ASSIGNMENT_CREATED='
                . ($assignmentCreated ? 'True' : 'False'),
            );

            $output->writeln('TENANT_ACTIVE=True');
            $output->writeln('USER_ACTIVE=True');
            $output->writeln('ADMIN_ROLE=ROLE_ADMIN');
            $output->writeln('PASSWORD_STORED_IN_CLEAR=False');

            return Command::SUCCESS;
        } catch (\Throwable $exception) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            $output->writeln(
                '<error>Bootstrap failed: '
                . $exception->getMessage()
                . '</error>',
            );

            return Command::FAILURE;
        }
    }
}
