<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Application\Security;

use App\Identity\Application\Security\PasswordPolicy;
use PHPUnit\Framework\TestCase;

final class RecoveredPasswordPolicyTest extends TestCase
{
    public function testAcceptsStrongIndependentPassword(): void
    {
        self::assertSame([], (new PasswordPolicy())->violations('V7!mQ9#rT2@z', 'teacher@example.test'));
    }
    public function testRejectsShortPassword(): void
    {
        self::assertNotEmpty((new PasswordPolicy())->violations('A1!b', 'teacher@example.test'));
    }
    public function testRejectsIdentifierInPassword(): void
    {
        self::assertContains('La contraseña no debe contener su usuario.', (new PasswordPolicy())->violations('Teacher!93Zx', 'teacher@example.test'));
    }
    public function testRejectsExcessiveLength(): void
    {
        self::assertNotEmpty((new PasswordPolicy())->violations(str_repeat('Az1!', 33), 'teacher@example.test'));
    }
}
