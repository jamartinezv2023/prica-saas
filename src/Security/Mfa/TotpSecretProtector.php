<?php

declare(strict_types=1);

namespace App\Security\Mfa;

/** Encrypts TOTP secrets at rest; tenant and user identifiers are authenticated AAD. */
final class TotpSecretProtector
{
    private const PREFIX = 'v1.';

    public function __construct(private readonly string $key)
    {
        if (strlen($key) !== 32) {
            throw new \InvalidArgumentException('La clave MFA debe tener 32 bytes binarios.');
        }
        if (!function_exists('openssl_encrypt') || !function_exists('openssl_decrypt')) {
            throw new \RuntimeException('La extensión OpenSSL es obligatoria.');
        }
    }

    public static function fromBase64Key(string $encoded): self
    {
        $key = base64_decode($encoded, true);
        if ($key === false || strlen($key) !== 32 || base64_encode($key) !== $encoded) {
            throw new \InvalidArgumentException('La clave MFA debe ser Base64 canónico de 32 bytes.');
        }
        return new self($key);
    }

    public function encrypt(string $secret, string $tenantId, string $userId): string
    {
        $this->assertContext($tenantId, $userId);
        if ($secret === '' || strlen($secret) > 128) {
            throw new \InvalidArgumentException('Longitud de secreto TOTP no válida.');
        }
        $nonce = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($secret, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $nonce, $tag, self::aad($tenantId, $userId), 16);
        if ($ciphertext === false || strlen($tag) !== 16) {
            throw new \RuntimeException('No fue posible cifrar el secreto MFA.');
        }
        $encoded = self::PREFIX . rtrim(strtr(base64_encode($nonce . $tag . $ciphertext), '+/', '-_'), '=');
        if (strlen($encoded) > 500) {
            throw new \RuntimeException('El secreto cifrado supera el límite de persistencia.');
        }
        return $encoded;
    }

    public function decrypt(string $encoded, string $tenantId, string $userId): string
    {
        $this->assertContext($tenantId, $userId);
        if (!str_starts_with($encoded, self::PREFIX) || strlen($encoded) > 500) {
            throw new \DomainException('Formato de secreto MFA no reconocido.');
        }
        $payload = substr($encoded, strlen(self::PREFIX));
        if ($payload === '' || preg_match('/^[A-Za-z0-9_-]+$/D', $payload) !== 1) {
            throw new \DomainException('Formato de secreto MFA inválido.');
        }
        $raw = base64_decode(strtr($payload, '-_', '+/') . str_repeat('=', (4 - strlen($payload) % 4) % 4), true);
        if ($raw === false || strlen($raw) < 29 || rtrim(strtr(base64_encode($raw), '+/', '-_'), '=') !== $payload) {
            throw new \DomainException('Carga cifrada MFA inválida.');
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), self::aad($tenantId, $userId));
        if ($plain === false || $plain === '') {
            throw new \DomainException('No fue posible autenticar el secreto MFA.');
        }
        return $plain;
    }

    private function assertContext(string $tenantId, string $userId): void
    {
        if ($tenantId === '' || $userId === '') {
            throw new \InvalidArgumentException('Tenant y usuario son obligatorios.');
        }
    }

    private static function aad(string $tenantId, string $userId): string
    {
        return 'PRICA-MFA-v1|' . strlen($tenantId) . ':' . $tenantId . '|' . strlen($userId) . ':' . $userId;
    }
}
