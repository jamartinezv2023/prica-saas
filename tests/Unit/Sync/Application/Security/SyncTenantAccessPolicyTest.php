<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sync\Application\Security;

use App\Shared\Domain\Tenant\TenantId;
use App\Sync\Application\Security\SyncTenantAccessDenied;
use App\Sync\Application\Security\SyncTenantAccessPolicy;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class SyncTenantAccessPolicyTest extends TestCase
{
    public function testAllowsSameTenantAcrossIdentityRequestAndEnvelope(): void
    {
        $tenantId = $this->tenantId();

        $policy = new SyncTenantAccessPolicy();

        $policy->assertAuthorized(
            $tenantId,
            $tenantId,
            $tenantId
        );

        self::addToAssertionCount(1);
    }

    public function testRejectsRequestedTenantDifferentFromAuthenticatedTenant(): void
    {
        $authenticatedTenantId = $this->tenantId();

        $this->expectException(
            SyncTenantAccessDenied::class
        );

        (new SyncTenantAccessPolicy())
            ->assertAuthorized(
                $authenticatedTenantId,
                $this->tenantId(),
                $authenticatedTenantId
            );
    }

    public function testRejectsEnvelopeTenantDifferentFromAuthenticatedTenant(): void
    {
        $authenticatedTenantId = $this->tenantId();

        $this->expectException(
            SyncTenantAccessDenied::class
        );

        (new SyncTenantAccessPolicy())
            ->assertAuthorized(
                $authenticatedTenantId,
                $authenticatedTenantId,
                $this->tenantId()
            );
    }

    public function testRejectsMatchingRequestAndEnvelopeWhenIdentityBelongsToAnotherTenant(): void
    {
        $foreignTenantId = $this->tenantId();

        $this->expectException(
            SyncTenantAccessDenied::class
        );

        (new SyncTenantAccessPolicy())
            ->assertAuthorized(
                $this->tenantId(),
                $foreignTenantId,
                $foreignTenantId
            );
    }

    private function tenantId(): TenantId
    {
        return new TenantId(
            Uuid::v7()->toRfc4122()
        );
    }
}
