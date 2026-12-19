<?php

declare(strict_types=1);

namespace App\Tests\Unit\Support\Database;

use App\Tests\Support\Database\SyntheticDestinationIdentityComparator;
use PHPUnit\Framework\TestCase;

final class SyntheticDestinationIdentityComparatorTest extends TestCase
{
    /** @return array<string, string> */
    private function identity(): array
    {
        return [
            'driver' => 'pdo_mysql',
            'host' => 'synthetic.invalid',
            'port' => '3306',
            'database' => 'synthetic_db',
            'username' => 'synthetic_user',
        ];
    }

    public function testExactMatchIsAccepted(): void
    {
        $identity = $this->identity();

        self::assertTrue(
            (new SyntheticDestinationIdentityComparator())
                ->matches($identity, $identity)
        );
    }

    public function testEveryIdentityFieldMustMatch(): void
    {
        foreach ([
            'driver' => 'pdo_pgsql',
            'host' => 'other.invalid',
            'port' => '3307',
            'database' => 'other_db',
            'username' => 'other_user',
        ] as $field => $replacement) {
            $expected = $this->identity();
            $actual = $this->identity();
            $actual[$field] = $replacement;

            self::assertFalse(
                (new SyntheticDestinationIdentityComparator())
                    ->matches($expected, $actual),
                $field
            );
        }
    }

    public function testUnknownKeysAreRejectedOnBothSides(): void
    {
        $valid = $this->identity();
        $invalid = $valid;
        $invalid['unexpected'] = 'synthetic';

        $comparator = new SyntheticDestinationIdentityComparator();

        self::assertFalse($comparator->matches($valid, $invalid));
        self::assertFalse($comparator->matches($invalid, $valid));
    }

    public function testMissingKeysAreRejectedOnBothSides(): void
    {
        $valid = $this->identity();
        $invalid = $valid;
        unset($invalid['database']);

        $comparator = new SyntheticDestinationIdentityComparator();

        self::assertFalse($comparator->matches($valid, $invalid));
        self::assertFalse($comparator->matches($invalid, $valid));
    }

    public function testInvalidValuesAreRejected(): void
    {
        $valid = $this->identity();
        $comparator = new SyntheticDestinationIdentityComparator();

        foreach ([null, '', '   ', 3306, false, []] as $value) {
            $invalid = $valid;
            $invalid['port'] = $value;

            self::assertFalse($comparator->matches($valid, $invalid));
            self::assertFalse($comparator->matches($invalid, $valid));
        }
    }

    public function testCapitalizedKeyIsRejected(): void
    {
        $valid = $this->identity();
        $invalid = $valid;

        unset($invalid['host']);
        $invalid['HOST'] = 'synthetic.invalid';

        $comparator = new SyntheticDestinationIdentityComparator();

        self::assertFalse($comparator->matches($valid, $invalid));
        self::assertFalse($comparator->matches($invalid, $valid));
    }
}
