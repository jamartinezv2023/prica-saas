<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Academic\Application\Security\TeacherAssignmentAccessPolicy;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGroup;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\TeachingAssignment;
use App\Controller\PedagogicalHistoryController;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\Role;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\UserRole;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use App\Tracking\Application\Query\PedagogicalHistory;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Uid\Uuid;
use Twig\Environment;

final class PedagogicalHistoryNoAssignmentTest extends TestCase
{
    /**
     * @template T of object
     * @param class-string<T> $class
     * @param array<string, mixed> $values
     * @return T
     */
    private static function synthetic(string $class, array $values): object
    {
        $object = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        foreach ($values as $property => $value) {
            (new \ReflectionClass($class))->getProperty($property)->setValue($object, $value);
        }
        return $object;
    }

    public function testAuthorizedReaderWithoutAssignmentsSeesNoGroupsStudentsOrHistory(): void
    {
        $tenant = self::synthetic(Tenant::class, ['id' => Uuid::v4()]);
        $user = self::synthetic(User::class, [
            'id' => Uuid::v4(),
            'tenant' => $tenant,
            'roleAssignments' => new ArrayCollection(),
        ]);
        $role = self::synthetic(Role::class, [
            'id' => Uuid::v4(),
            'tenantId' => $tenant->id(),
            'code' => 'ROLE_PEDAGOGICAL_HISTORY_READER',
            'name' => 'Lector de historia pedagogica',
            'system' => false,
        ]);
        $userRole = self::synthetic(UserRole::class, [
            'tenant' => $tenant,
            'user' => $user,
            'role' => $role,
            'assignedAt' => new \DateTimeImmutable(),
        ]);
        (new \ReflectionClass(User::class))->getProperty('roleAssignments')
            ->setValue($user, new ArrayCollection([$userRole]));
        self::assertContains('ROLE_PEDAGOGICAL_HISTORY_READER', $user->getRoles());

        $group = self::synthetic(AcademicGroup::class, [
            'id' => Uuid::v4(),
            'tenant' => $tenant,
            'code' => '10-1',
            'name' => 'Decimo 1',
            'active' => true,
        ]);
        $assignments = $this->createMock(EntityRepository::class);
        $assignments->expects(self::once())->method('findBy')
            ->with(['tenant' => $tenant, 'teacher' => $user, 'active' => true])
            ->willReturn([]);
        $groups = $this->createMock(EntityRepository::class);
        $groups->expects(self::once())->method('findBy')
            ->with(['tenant' => $tenant, 'active' => true], ['name' => 'ASC'])
            ->willReturn([$group]);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::exactly(2))->method('getRepository')
            ->willReturnCallback(static function (string $class) use ($assignments, $groups): EntityRepository {
                return match ($class) {
                    TeachingAssignment::class => $assignments,
                    AcademicGroup::class => $groups,
                    default => throw new \RuntimeException('UNEXPECTED_REPOSITORY=' . $class),
                };
            });
        $captured = null;
        $twig = $this->createMock(Environment::class);
        $twig->expects(self::once())->method('render')
            ->willReturnCallback(static function ($template, array $parameters) use (&$captured): string {
                self::assertSame('pedagogical_history/index.html.twig', $template);
                $captured = $parameters;
                return 'ISOLATION_TEST_RENDERED';
            });
        $checker = new class implements AuthorizationCheckerInterface {
            public function isGranted(mixed $attribute, mixed $subject = null, ?AccessDecision $accessDecision = null): bool
            {
                return $attribute === 'IS_AUTHENTICATED_FULLY';
            }
        };
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
        $container = new ContainerBuilder();
        $container->set('security.authorization_checker', $checker);
        $container->set('security.token_storage', $tokens);
        $container->set('twig', $twig);
        $history = (new \ReflectionClass(PedagogicalHistory::class))->newInstanceWithoutConstructor();
        $controller = new PedagogicalHistoryController();
        $controller->setContainer($container);
        $response = $controller->index(
            Request::create('/pedagogical-history', 'GET'),
            $em,
            $history,
            new TeacherAssignmentAccessPolicy()
        );
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('ISOLATION_TEST_RENDERED', $response->getContent());
        self::assertIsArray($captured);
        self::assertSame([], $captured['groups']);
        self::assertSame([], $captured['students']);
        self::assertSame([], $captured['records']);
        self::assertNull($captured['selectedGroupId']);
        self::assertNull($captured['selectedStudentId']);
    }
}
