<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity;

use App\Identity\Domain\ValueObject\PersonDocumentType;
use PHPUnit\Framework\TestCase;

final class PersonDocumentTypeTest extends TestCase
{
    public function testItDefinesTheExpectedPersonDocumentTypes(): void
    {
        self::assertSame(
            [
                'RC',
                'TI',
                'CC',
                'TE',
                'CE',
                'PA',
                'DE',
                'PEP',
                'PPT',
            ],
            array_map(
                static fn (PersonDocumentType $type): string => $type->value,
                PersonDocumentType::cases()
            )
        );
    }

    public function testCedulaDeCiudadaniaIsTheDefault(): void
    {
        self::assertSame(
            PersonDocumentType::CC,
            PersonDocumentType::default()
        );
    }

    public function testEveryTypeHasANonEmptyLabel(): void
    {
        $labels = PersonDocumentType::labels();

        foreach (PersonDocumentType::cases() as $type) {
            self::assertArrayHasKey($type->value, $labels);
            self::assertNotSame('', trim($labels[$type->value]));
        }
    }

    public function testChoicesPreserveTheEnumOrder(): void
    {
        self::assertSame(
            [
                'RC',
                'TI',
                'CC',
                'TE',
                'CE',
                'PA',
                'DE',
                'PEP',
                'PPT',
            ],
            array_keys(PersonDocumentType::choices())
        );
    }

    public function testUnknownDocumentTypeIsRejectedByBackedEnum(): void
    {
        self::assertNull(
            PersonDocumentType::tryFrom('UNKNOWN')
        );
    }
}