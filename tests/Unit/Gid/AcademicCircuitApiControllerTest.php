<?php

declare(strict_types=1);

namespace App\Tests\Unit\Gid;

use App\Academic\Application\Security\TeacherAssignmentAccessPolicy;
use App\Academic\Domain\ValueObject\EducationStage;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\{AcademicGrade, AcademicGroup, AcademicYear, SchoolShift, Subject, SubjectArea, TeachingAssignment};
use App\Controller\AcademicCircuitApiController;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\{Role, User, UserRole};
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Campus, Institution, Tenant};
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Uid\Uuid;

final class AcademicCircuitApiControllerTest extends TestCase
{
    /** @return array{User, TeachingAssignment} */
    private function context(): array
    {
        $now = new \DateTimeImmutable('today');
        $yearNumber = (int) $now->format('Y');
        $tenant = new Tenant('hal-test', 'Synthetic');
        $tenant->activate();
        $institution = new Institution($tenant, 'School');
        $campus = new Campus($tenant, $institution, 'Campus');
        $year = new AcademicYear($tenant, $yearNumber, $now->setDate($yearNumber, 1, 1), $now->setDate($yearNumber, 12, 31));
        $year->activate();
        $grade = new AcademicGrade($tenant, '10', 'Grade', EducationStage::MEDIA, 10);
        $shift = new SchoolShift($tenant, $campus, 'AM', 'Morning');
        $group = new AcademicGroup($tenant, $year, $grade, $shift, '10-1', 'Group');
        $area = new SubjectArea($tenant, 'SCI', 'Science');
        $subject = new Subject($tenant, $area, 'PHY', 'Physics');
        $teacher = new User($tenant, 'hal@example.test', 'synthetic-hash');
        $teacher->activate();
        new UserRole($tenant, $teacher, Role::tenant($tenant->id(), 'ROLE_TEACHER', 'Teacher'));

        return [$teacher, new TeachingAssignment($tenant, $teacher, $subject, $group)];
    }

    private function controller(User $user): AcademicCircuitApiController
    {
        $container = new ContainerBuilder();
        $checker = $this->createMock(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(static fn(mixed $role): bool => $role === 'IS_AUTHENTICATED_FULLY' || in_array($role, $user->getRoles(), true));
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
        $router = $this->createMock(RouterInterface::class);
        $router->method('generate')->willReturnCallback(static function (string $route, array $params, int $referenceType): string {
            self::assertSame(UrlGeneratorInterface::ABSOLUTE_PATH, $referenceType);

            return '/' . $route . '?' . http_build_query($params);
        });
        $container->set('security.authorization_checker', $checker);
        $container->set('security.token_storage', $tokens);
        $container->set('router', $router);
        $controller = new AcademicCircuitApiController();
        $controller->setContainer($container);

        return $controller;
    }

    public function testCollectionAndExactRecordExposeOnlyScopedHalResources(): void
    {
        [$teacher, $assignment] = $this->context();
        $id = $assignment->id()->toRfc4122();
        $first = Uuid::v4()->toRfc4122();
        $last = Uuid::v4()->toRfc4122();
        $row = ['id' => $first, 'category' => 'ACADEMIC', 'scope' => 'individual', 'period_id' => 'period', 'title' => 'Academic', 'created_at' => '2026-06-01', 'details' => '{"alert_level":"high"}'];
        $rows = [$row];
        for ($index = 1; $index < 50; ++$index) {
            $rows[] = ['id' => Uuid::v4()->toRfc4122()] + $row;
        }
        $rows[] = ['id' => $last, 'category' => 'IMPROVEMENT', 'scope' => 'selected', 'period_id' => 'period', 'title' => 'Plan', 'created_at' => '2026-06-01', 'details' => '{"plan_status":"draft"}'];
        $db = $this->createMock(Connection::class);
        $db->expects(self::exactly(4))->method('fetchAllAssociative')
            ->with(self::callback(static function (string $sql): bool {
                foreach (['tenant_id=:tenant', 'author_id=:author', 'assignment_id=:assignment'] as $predicate) {
                    self::assertStringContainsString($predicate, $sql);
                }

                return true;
            }), ['tenant' => $teacher->tenantId()->toRfc4122(), 'author' => $teacher->id()->toRfc4122(), 'assignment' => $id])
            ->willReturn($rows);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::exactly(5))->method('find')->with(TeachingAssignment::class, $assignment->id())->willReturn($assignment);
        $em->method('getConnection')->willReturn($db);
        $controller = $this->controller($teacher);
        $policy = new TeacherAssignmentAccessPolicy();
        $response = $controller->index($id, Request::create('/'), $em, $policy);
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('application/hal+json', (string) $response->headers->get('Content-Type'));
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $body = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertCount(50, $body['items']);
        self::assertSame('high', $body['items'][0]['alert']);
        self::assertNull($body['items'][0]['status']);
        self::assertStringContainsString('page=2', $body['_links']['next']['href']);
        self::assertArrayNotHasKey('prev', $body['_links']);
        self::assertStringContainsString('#record-' . $first, $body['items'][0]['_links']['consult']['href']);
        $page = json_decode((string) $controller->index($id, Request::create('/?page=2'), $em, $policy)->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertCount(1, $page['items']);
        self::assertSame($last, $page['items'][0]['id']);
        self::assertSame('draft', $page['items'][0]['status']);
        self::assertNull($page['items'][0]['alert']);
        self::assertStringContainsString('page=1', $page['_links']['prev']['href']);
        self::assertArrayNotHasKey('next', $page['_links']);
        $detail = json_decode((string) $controller->index($id, Request::create('/?record=' . $last), $em, $policy)->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($last, $detail['id']);
        self::assertStringContainsString('record=' . $last, $detail['_links']['self']['href']);
        self::assertArrayHasKey('collection', $detail['_links']);
        self::assertSame(404, $controller->index($id, Request::create('/?record=unknown'), $em, $policy)->getStatusCode());
        self::assertSame(422, $controller->index($id, Request::create('/?page=0'), $em, $policy)->getStatusCode());
    }

    public function testMalformedOrInactiveAssignmentCannotQueryAcademicRecords(): void
    {
        [$teacher, $assignment] = $this->context();
        $assignment->deactivate();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('find')->with(TeachingAssignment::class, $assignment->id())->willReturn($assignment);
        $em->expects(self::never())->method('getConnection');
        $controller = $this->controller($teacher);
        $policy = new TeacherAssignmentAccessPolicy();
        self::assertSame(404, $controller->index('invalid', Request::create('/'), $em, $policy)->getStatusCode());
        self::assertSame(404, $controller->index($assignment->id()->toRfc4122(), Request::create('/'), $em, $policy)->getStatusCode());
    }
}
