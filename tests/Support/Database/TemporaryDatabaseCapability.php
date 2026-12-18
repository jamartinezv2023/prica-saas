<?php

declare(strict_types=1);

namespace App\Tests\Support\Database;

final class TemporaryDatabaseCapability
{
    private bool $revoked = false;

    private function __construct(
        private readonly MariaDBTestEnvironment $owner
    ) {}

    public static function issue(
        MariaDBTestEnvironment $owner
    ): self {
        throw new \RuntimeException(
            'Temporary database capability issuance is disabled.'
        );
    }

    public function assertValidFor(
        MariaDBTestEnvironment $owner
    ): void {
        if ($this->revoked || $this->owner !== $owner) {
            throw new \RuntimeException(
                'Temporary database capability is invalid.'
            );
        }
    }

    public function revoke(): void
    {
        $this->revoked = true;
    }
}
