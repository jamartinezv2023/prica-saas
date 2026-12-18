<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\ApiAccessToken;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use PHPUnit\Framework\TestCase;

final class ApiAccessTokenTest extends TestCase
{
    public function testHashesPlainTokenWithoutStoringIt(): void
    {
        $plainToken = 'prica_test_token';

        $hash = ApiAccessToken::hash(
            $plainToken
        );

        self::assertSame(
            64,
            strlen($hash)
        );

        self::assertSame(
            hash('sha256', $plainToken),
            $hash
        );

        self::assertNotSame(
            $plainToken,
            $hash
        );
    }

    public function testIsUsableInsideValidityWindow(): void
    {
        $createdAt = new \DateTimeImmutable(
            '2026-08-18T07:00:00+00:00'
        );

        $token = $this->token(
            $createdAt,
            $createdAt->modify('+1 hour')
        );

        self::assertTrue(
            $token->isUsableAt(
                $createdAt->modify('+30 minutes')
            )
        );
    }

    public function testIsNotUsableAtExpiration(): void
    {
        $createdAt = new \DateTimeImmutable(
            '2026-08-18T07:00:00+00:00'
        );

        $expiresAt = $createdAt->modify('+1 hour');

        $token = $this->token(
            $createdAt,
            $expiresAt
        );

        self::assertFalse(
            $token->isUsableAt(
                $expiresAt
            )
        );
    }

    public function testIsNotUsableAfterRevocation(): void
    {
        $createdAt = new \DateTimeImmutable(
            '2026-08-18T07:00:00+00:00'
        );

        $token = $this->token(
            $createdAt,
            $createdAt->modify('+1 hour')
        );

        $token->revoke(
            $createdAt->modify('+10 minutes')
        );

        self::assertFalse(
            $token->isUsableAt(
                $createdAt->modify('+20 minutes')
            )
        );
    }

    public function testRejectsExpirationBeforeCreation(): void
    {
        $createdAt = new \DateTimeImmutable(
            '2026-08-18T07:00:00+00:00'
        );

        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->token(
            $createdAt,
            $createdAt
        );
    }

    public function testRejectsInvalidHash(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        new ApiAccessToken(
            $this->user(),
            'not-a-sha256-hash',
            new \DateTimeImmutable(
                '2026-08-18T07:00:00+00:00'
            ),
            new \DateTimeImmutable(
                '2026-08-18T08:00:00+00:00'
            )
        );
    }

    private function token(
        \DateTimeImmutable $createdAt,
        \DateTimeImmutable $expiresAt
    ): ApiAccessToken {
        return new ApiAccessToken(
            $this->user(),
            ApiAccessToken::hash(
                'prica_test_token'
            ),
            $createdAt,
            $expiresAt
        );
    }

    private function user(): User
    {
        return new User(
            new Tenant(
                'institution-a',
                'Institution A'
            ),
            'teacher@example.test',
            'password-hash'
        );
    }
}
