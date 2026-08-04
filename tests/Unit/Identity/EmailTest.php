<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity;

use App\Identity\Domain\Model\Email;
use PHPUnit\Framework\TestCase;

final class EmailTest extends TestCase
{
    public function testNormalizaCorreoValido(): void
    {
        $email = new Email('  DOCENTE@EJEMPLO.EDU.CO ');

        self::assertSame('docente@ejemplo.edu.co', $email->value);
    }

    public function testRechazaCorreoInvalido(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Email('correo-invalido');
    }
}
