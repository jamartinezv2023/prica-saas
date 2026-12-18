<?php

declare(strict_types=1);

namespace App\Tests\Unit\Support\Database;

use App\Tests\Support\Database\MariaDBTestEnvironment;
use App\Tests\Support\Database\TemporaryDatabaseCapability;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class TemporaryDatabaseCapabilityTest extends TestCase
{
    private function owner(): MariaDBTestEnvironment
    {
        return (new ReflectionClass(
            MariaDBTestEnvironment::class
        ))->newInstanceWithoutConstructor();
    }

    private function syntheticCapability(
        MariaDBTestEnvironment $owner
    ): TemporaryDatabaseCapability {
        $reflection = new ReflectionClass(
            TemporaryDatabaseCapability::class
        );

        $capability = $reflection->newInstanceWithoutConstructor();

        $reflection->getProperty('owner')->setValue(
            $capability,
            $owner
        );

        $reflection->getProperty('revoked')->setValue(
            $capability,
            false
        );

        return $capability;
    }

    public function testIssuanceIsDisabled(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(
            'Temporary database capability issuance is disabled.'
        );

        TemporaryDatabaseCapability::issue($this->owner());
    }

    public function testSyntheticCapabilityAcceptsOriginalOwner(): void
    {
        $owner = $this->owner();
        $capability = $this->syntheticCapability($owner);

        $capability->assertValidFor($owner);

        self::assertSame($owner, (new \ReflectionProperty(TemporaryDatabaseCapability::class, 'owner'))->getValue($capability));
    }

    public function testSyntheticCapabilityRejectsDifferentOwner(): void
    {
        $owner = $this->owner();
        $capability = $this->syntheticCapability($owner);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(
            'Temporary database capability is invalid.'
        );

        $capability->assertValidFor($this->owner());
    }

    public function testSyntheticCapabilityRejectsRevocation(): void
    {
        $owner = $this->owner();
        $capability = $this->syntheticCapability($owner);

        $capability->revoke();

        $this->expectException(\RuntimeException::class);

        $capability->assertValidFor($owner);
    }

    public function testSyntheticCapabilityRevocationIsIrreversible(): void
    {
        $owner = $this->owner();
        $capability = $this->syntheticCapability($owner);

        $capability->revoke();
        $capability->revoke();

        $this->expectException(\RuntimeException::class);

        $capability->assertValidFor($owner);
    }
}
