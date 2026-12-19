<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity;

use App\Controller\ProfileController;
use App\Identity\Application\Security\PasswordPolicy;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\{Person, User};
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

final class ProfileLifecycleTest extends TestCase
{
    private ProfileController $controller;
    private Person $person;
    private User $user;
    private Session $session;
    private RequestStack $stack;
    private int $flushes = 0;

    protected function setUp(): void
    {
        $tenant = new Tenant('profile-synthetic', 'School');
        $this->person = new Person($tenant, 'Original', 'Name');
        $this->user = new User($tenant, 'teacher@example.test', 'old-synthetic-hash', $this->person);
        $this->user->activate();
        $this->controller = new ProfileController();
        $this->session = new Session(new MockArraySessionStorage());
        $this->stack = new RequestStack();
        $this->configure($this->user);
    }

    private function configure(?User $user): void
    {
        $checker = $this->createMock(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn($user !== null);
        $tokens = new TokenStorage();
        if ($user !== null) {
            $tokens->setToken(new UsernamePasswordToken($user, 'main', ['ROLE_USER']));
        }
        $csrf = $this->createMock(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturnCallback(static fn(CsrfToken $token): bool => $token->getValue() === $token->getId());
        $router = $this->createMock(RouterInterface::class);
        $router->method('generate')->willReturnCallback(static fn(string $route): string => '/' . $route);
        $twig = $this->createMock(Environment::class);
        $twig->method('render')->willReturnCallback(static fn(string $template): string => $template);
        $container = new ContainerBuilder();
        $container->set('security.authorization_checker', $checker);
        $container->set('security.token_storage', $tokens);
        $container->set('security.csrf.token_manager', $csrf);
        $container->set('router', $router);
        $container->set('request_stack', $this->stack);
        $container->set('twig', $twig);
        $this->controller->setContainer($container);
    }

    /** @param array<string,string> $form */
    private function request(array $form): Request
    {
        if ($this->stack->getCurrentRequest() !== null) {
            $this->stack->pop();
        }
        $request = Request::create('/profile', 'POST', $form);
        $request->setSession($this->session);
        $this->stack->push($request);

        return $request;
    }

    private function database(): EntityManagerInterface
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('flush')->willReturnCallback(function (): void {
            ++$this->flushes;
        });
        $em->expects(self::never())->method('persist');

        return $em;
    }

    private function assertFlushes(int $expected): void
    {
        self::assertSame($expected, $this->flushes);
    }

    public function testProfileRequiresAuthentication(): void
    {
        $this->configure(null);
        $this->expectException(AccessDeniedException::class);
        $this->controller->profile();
    }

    public function testProfileRejectsForgedCsrf(): void
    {
        $this->expectException(AccessDeniedException::class);
        try {
            $this->controller->update($this->request(['_token' => 'invalid']), $this->database());
        } finally {
            $this->assertFlushes(0);
        }
    }

    public function testDocumentFieldsAreCoherentAndOptionalDefaultIsNotPersisted(): void
    {
        $em = $this->database();
        self::assertSame('profile/index.html.twig', $this->controller->profile()->getContent());
        self::assertSame('profile/password.html.twig', $this->controller->password()->getContent());
        $form = ['_token' => 'profile_update', 'first_names' => 'Updated', 'last_names' => 'Teacher', 'document_type' => 'CC'];
        foreach ([['document_type' => 'CE'], ['document_type' => '', 'document_number' => '100001'], ['document_type' => 'UNKNOWN', 'document_number' => '100001'], ['first_names' => '']] as $invalid) {
            self::assertSame(302, $this->controller->update($this->request(array_replace($form, $invalid)), $em)->getStatusCode());
            self::assertNotEmpty($this->session->getFlashBag()->get('error'));
        }
        $this->assertFlushes(0);
        $this->controller->update($this->request($form), $em);
        self::assertNull($this->person->documentType());
        self::assertNull($this->person->documentNumber());
        $this->assertFlushes(1);
        $this->controller->update($this->request($form + ['document_number' => '100001', 'personal_email' => 'Teacher@EXAMPLE.TEST', 'phone' => '3000000000']), $em);
        self::assertSame('Updated', $this->person->firstNames());
        self::assertSame('Teacher', $this->person->lastNames());
        self::assertSame('CC', $this->person->documentType());
        self::assertSame('100001', $this->person->documentNumber());
        self::assertSame('teacher@example.test', $this->person->personalEmail());
        self::assertSame('3000000000', $this->person->phone());
        $this->assertFlushes(2);
    }

    public function testPasswordChangedOnlyWithCurrentPasswordMatchingConfirmationAndPolicy(): void
    {
        $em = $this->database();
        $hasher = $this->createMock(UserPasswordHasherInterface::class);
        $hasher->method('isPasswordValid')->willReturnCallback(fn(User $user, string $password): bool => $user === $this->user && $password === 'old-synthetic');
        $hasher->expects(self::once())->method('hashPassword')->with($this->user, 'Synthetic!Secure42')->willReturn('new-synthetic-hash');
        $policy = new PasswordPolicy();
        $valid = ['_token' => 'profile_password_update', 'current_password' => 'old-synthetic', 'new_password' => 'Synthetic!Secure42', 'new_password_confirmation' => 'Synthetic!Secure42'];
        foreach ([['current_password' => 'wrong'], ['new_password_confirmation' => 'different'], ['new_password' => 'weak', 'new_password_confirmation' => 'weak']] as $invalid) {
            $response = $this->controller->updatePassword($this->request(array_replace($valid, $invalid)), $hasher, $policy, $em);
            self::assertSame('/app_profile_password', $response->headers->get('Location'));
            self::assertNotEmpty($this->session->getFlashBag()->get('error'));
            self::assertSame('old-synthetic-hash', $this->user->getPassword());
        }
        $this->assertFlushes(0);
        $response = $this->controller->updatePassword($this->request($valid), $hasher, $policy, $em);
        self::assertSame('/app_profile', $response->headers->get('Location'));
        self::assertSame('new-synthetic-hash', $this->user->getPassword());
        self::assertNotEmpty($this->session->getFlashBag()->get('success'));
        $this->assertFlushes(1);
    }
}
