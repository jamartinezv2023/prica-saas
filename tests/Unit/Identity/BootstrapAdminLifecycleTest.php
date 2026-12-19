<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity;

use App\Command\BootstrapAdminCommand;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\{Role, User, UserRole};
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class BootstrapAdminLifecycleTest extends TestCase
{
    private const PASSWORD = 'Only-synthetic-QA-2026!';
    private const HASH = 'synthetic-password-hash';
    /** @var list<object> */
    private array $persisted = [];
    /** @var list<string> */
    private array $events = [];
    private ?Tenant $tenant = null;
    private ?Role $role = null;
    private ?User $user = null;
    private ?UserRole $assignment = null;

    private function command(bool $fail = false): CommandTester
    {
        $database = $this->createMock(Connection::class);
        $database->method('beginTransaction')->willReturnCallback(function (): void {
            $this->events[] = 'begin';
        });
        $database->method('commit')->willReturnCallback(function (): void {
            $this->events[] = 'commit';
        });
        $database->method('isTransactionActive')->willReturn(true);
        $database->method('rollBack')->willReturnCallback(function (): void {
            $this->events[] = 'rollback';
        });
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($database);
        $em->method('getRepository')->willReturnCallback(function (string $class): EntityRepository {
            $repo = $this->createMock(EntityRepository::class);
            $repo->method('findOneBy')->willReturnCallback(function (array $criteria) use ($class): ?object {
                if ($class === Tenant::class) {
                    self::assertSame('synthetic-bootstrap', $criteria['slug']);

                    return $this->tenant;
                }
                if ($class === Role::class) {
                    self::assertSame($this->tenant?->id(), $criteria['tenantId']);
                    self::assertSame('ADMIN', $criteria['code']);

                    return $this->role;
                }
                if ($class === User::class) {
                    self::assertSame($this->tenant, $criteria['tenant']);
                    self::assertSame('admin@example.test', $criteria['email']);

                    return $this->user;
                }
                self::assertSame(UserRole::class, $class);
                self::assertSame($this->user, $criteria['user']);
                self::assertSame($this->role, $criteria['role']);

                return $this->assignment;
            });

            return $repo;
        });
        $em->method('persist')->willReturnCallback(function (object $entity): void {
            $this->persisted[] = $entity;
            if ($entity instanceof Tenant) {
                $this->tenant = $entity;
            } elseif ($entity instanceof Role) {
                $this->role = $entity;
            } elseif ($entity instanceof User) {
                $this->user = $entity;
            } elseif ($entity instanceof UserRole) {
                $this->assignment = $entity;
            }
        });
        $em->method('flush')->willReturnCallback(function () use ($fail): void {
            $this->events[] = 'flush';
            if ($fail) {
                throw new \RuntimeException('Synthetic write failure');
            }
        });
        $em->method('clear')->willReturnCallback(function (): void {
            $this->events[] = 'clear';
        });
        $hasher = $this->createMock(UserPasswordHasherInterface::class);
        $hasher->method('hashPassword')->willReturnCallback(function (User $user, string $password): string {
            self::assertSame($this->user, $user);
            self::assertSame(self::PASSWORD, $password);

            return self::HASH;
        });

        return new CommandTester(new BootstrapAdminCommand($em, $hasher));
    }

    private function runBootstrap(CommandTester $tester, string $name = 'Synthetic school', string $confirmation = self::PASSWORD): int
    {
        $tester->setInputs([' SYNTHETIC-BOOTSTRAP ', $name, ' ADMIN@EXAMPLE.TEST ', self::PASSWORD, $confirmation]);

        return $tester->execute([]);
    }

    public function testBootstrapCreatesOneTenantRoleUserAndAssignmentAndDoesNotPrintPassword(): void
    {
        $tester = $this->command();
        self::assertSame(Command::SUCCESS, $this->runBootstrap($tester));
        self::assertSame(['begin', 'flush', 'commit'], $this->events);
        self::assertCount(4, $this->persisted);
        self::assertInstanceOf(Tenant::class, $this->tenant);
        self::assertInstanceOf(Role::class, $this->role);
        self::assertInstanceOf(User::class, $this->user);
        self::assertInstanceOf(UserRole::class, $this->assignment);
        self::assertSame('ACTIVE', $this->tenant->status());
        self::assertSame('BASIC', $this->tenant->planCode());
        self::assertSame('admin@example.test', $this->user->email());
        self::assertSame(User::STATUS_ACTIVE, $this->user->status());
        self::assertSame(self::HASH, $this->user->getPassword());
        self::assertFalse($this->user->mustChangePassword());
        self::assertSame($this->tenant, $this->user->tenant());
        self::assertSame($this->role, $this->assignment->role());
        self::assertSame($this->user, $this->assignment->user());
        self::assertContains('ROLE_ADMIN', $this->user->getRoles());
        foreach (['TENANT_CREATED=True', 'ROLE_CREATED=True', 'USER_CREATED=True', 'ROLE_ASSIGNMENT_CREATED=True', 'PASSWORD_STORED_IN_CLEAR=False'] as $message) {
            self::assertStringContainsString($message, $tester->getDisplay());
        }
        self::assertStringNotContainsString(self::PASSWORD, $tester->getDisplay());
        $id = $this->user->id();
        $tester = $this->command();
        self::assertSame(Command::SUCCESS, $this->runBootstrap($tester, 'Renamed school'));
        self::assertSame(['begin', 'flush', 'commit', 'begin', 'flush', 'commit'], $this->events);
        self::assertCount(4, $this->persisted);
        self::assertInstanceOf(User::class, $this->user);
        self::assertInstanceOf(Tenant::class, $this->tenant);
        self::assertSame($id, $this->user->id());
        self::assertSame('Renamed school', $this->tenant->name());
        self::assertCount(1, $this->user->roleAssignments());
        foreach (['TENANT_CREATED=False', 'ROLE_CREATED=False', 'USER_CREATED=False', 'ROLE_ASSIGNMENT_CREATED=False'] as $message) {
            self::assertStringContainsString($message, $tester->getDisplay());
        }
    }

    public function testNoninteractiveAndMismatchedConfirmationNeverWrite(): void
    {
        $tester = $this->command();
        self::assertSame(Command::INVALID, $tester->execute([], ['interactive' => false]));
        self::assertStringContainsString('requires interactive mode', $tester->getDisplay());
        $tester = $this->command();
        self::assertSame(Command::INVALID, $this->runBootstrap($tester, 'Synthetic school', 'mismatch-qa'));
        self::assertStringContainsString('passwords do not match', $tester->getDisplay());
        self::assertSame([], $this->events);
        self::assertSame([], $this->persisted);
    }

    public function testFlushFailureRollsBackWithoutSuccessReceipt(): void
    {
        $tester = $this->command(true);
        self::assertSame(Command::FAILURE, $this->runBootstrap($tester));
        self::assertSame(['begin', 'flush', 'rollback'], $this->events);
        self::assertStringContainsString('Bootstrap failed', $tester->getDisplay());
        self::assertStringNotContainsString('Administrator bootstrap completed', $tester->getDisplay());
    }
}
