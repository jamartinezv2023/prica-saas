<?php

declare(strict_types=1);

namespace App\Tests\Support\Database;

final class SyntheticDestinationIdentityComparator
{
    private const FIELDS = [
        'driver',
        'host',
        'port',
        'database',
        'username',
    ];

    /**
     * @param array<array-key, mixed> $expected
     * @param array<array-key, mixed> $actual
     */
    public function matches(array $expected, array $actual): bool
    {
        if (!$this->validIdentity($expected)) {
            return false;
        }

        if (!$this->validIdentity($actual)) {
            return false;
        }

        foreach (self::FIELDS as $field) {
            if ($expected[$field] !== $actual[$field]) {
                return false;
            }
        }

        return true;
    }

    /** @param array<array-key, mixed> $identity */
    private function validIdentity(array $identity): bool
    {
        if (count($identity) !== count(self::FIELDS)) {
            return false;
        }

        foreach ($identity as $key => $value) {
            if (!is_string($key)) {
                return false;
            }

            if (!in_array($key, self::FIELDS, true)) {
                return false;
            }

            if (!is_string($value)) {
                return false;
            }

            if (trim($value) === '') {
                return false;
            }
        }

        foreach (self::FIELDS as $field) {
            if (!array_key_exists($field, $identity)) {
                return false;
            }
        }

        return true;
    }
}
