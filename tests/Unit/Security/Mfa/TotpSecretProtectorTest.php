<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Mfa;

use App\Security\Mfa\TotpSecretProtector;
use PHPUnit\Framework\TestCase;

final class TotpSecretProtectorTest extends TestCase
{
    public function testRoundTripAndRandomNonce(): void
    {
        $protector = new TotpSecretProtector(str_repeat('k', 32));
        $a = $protector->encrypt('JBSWY3DPEHPK3PXP', 'tenant-a', 'user-a');
        $b = $protector->encrypt('JBSWY3DPEHPK3PXP', 'tenant-a', 'user-a');
        self::assertNotSame($a, $b);
        self::assertSame('JBSWY3DPEHPK3PXP', $protector->decrypt($a, 'tenant-a', 'user-a'));
        self::assertLessThanOrEqual(500, strlen($a));
    }

    public function testRejectsWrongTenant(): void
    {
        $protector = new TotpSecretProtector(str_repeat('k', 32));
        $encrypted = $protector->encrypt('JBSWY3DPEHPK3PXP', 'tenant-a', 'user-a');
        $this->expectException(\DomainException::class);
        $protector->decrypt($encrypted, 'tenant-b', 'user-a');
    }

    public function testRejectsWrongUser(): void
    {
        $protector = new TotpSecretProtector(str_repeat('k', 32));
        $encrypted = $protector->encrypt('JBSWY3DPEHPK3PXP', 'tenant-a', 'user-a');
        $this->expectException(\DomainException::class);
        $protector->decrypt($encrypted, 'tenant-a', 'user-b');
    }

    public function testRejectsTamperedCiphertext(): void
    {
        $protector = new TotpSecretProtector(str_repeat('k', 32));
        $encrypted = $protector->encrypt('JBSWY3DPEHPK3PXP', 'tenant-a', 'user-a');
        $last = substr($encrypted, -2, 1);
        $tampered = substr($encrypted, 0, -2) . ($last === 'A' ? 'B' : 'A') . substr($encrypted, -1);
        $this->expectException(\DomainException::class);
        $protector->decrypt($tampered, 'tenant-a', 'user-a');
    }

    public function testRejectsInvalidKeyLength(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new TotpSecretProtector('short');
    }
}
