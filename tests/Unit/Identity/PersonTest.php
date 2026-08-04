<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\Person;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use PHPUnit\Framework\TestCase;

final class PersonTest extends TestCase
{
    public function testCreaPersona(): void
    {
        $person = new Person(
            $this->createTenant(),
            'José Alfredo',
            'Martínez Valdés'
        );

        self::assertSame(
            'José Alfredo Martínez Valdés',
            $person->fullName()
        );
        self::assertNull($person->documentNumber());
    }

    public function testPermiteRegistrarDocumento(): void
    {
        $person = $this->createPerson();

        $person->changeDocument('CC', '123456789');

        self::assertSame('CC', $person->documentType());
        self::assertSame(
            '123456789',
            $person->documentNumber()
        );
    }

    public function testExigeDocumentoCompleto(): void
    {
        $person = $this->createPerson();

        $this->expectException(\InvalidArgumentException::class);

        $person->changeDocument('CC', null);
    }

    public function testNormalizaCorreo(): void
    {
        $person = $this->createPerson();

        $person->changeContact(
            ' PERSONA@EJEMPLO.COM ',
            '3001234567'
        );

        self::assertSame(
            'persona@ejemplo.com',
            $person->personalEmail()
        );
    }

    private function createPerson(): Person
    {
        return new Person(
            $this->createTenant(),
            'Ana',
            'Gómez'
        );
    }

    private function createTenant(): Tenant
    {
        return new Tenant(
            'institucion-demo',
            'Institución Demo'
        );
    }
}
