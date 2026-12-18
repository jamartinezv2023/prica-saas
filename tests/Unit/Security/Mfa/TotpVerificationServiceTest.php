<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Mfa;

use App\Security\Mfa\TotpVerificationService;
use PHPUnit\Framework\TestCase;

final class TotpVerificationServiceTest extends TestCase
{
    // RFC 6238 SHA-1 vector: 8 digits 94287082 -> 6 digits 287082 at t=59.
    private const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    public function testRfcVector(): void
    {
        self::assertTrue((new TotpVerificationService())->verify(self::RFC_SECRET, '287082', 59, 0));
    }

    public function testRejectsIncorrectCode(): void
    {
        self::assertFalse((new TotpVerificationService())->verify(self::RFC_SECRET, '000000', 59, 0));
    }

    public function testRejectsMalformedInput(): void
    {
        $service = new TotpVerificationService();
        self::assertFalse($service->verify('BAD!', '287082', 59));
        self::assertFalse($service->verify(self::RFC_SECRET, '28708', 59));
        self::assertFalse($service->verify(self::RFC_SECRET, '287082', -1));
        self::assertFalse($service->verify(self::RFC_SECRET, '287082', 59, 2));
    }

    public function testAdjacentWindow(): void
    {
        $service = new TotpVerificationService();
        self::assertTrue($service->verify(self::RFC_SECRET, '287082', 89, 1));
        self::assertFalse($service->verify(self::RFC_SECRET, '287082', 89, 0));
    }
}
