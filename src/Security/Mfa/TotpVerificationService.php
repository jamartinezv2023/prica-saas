<?php

declare(strict_types=1);

namespace App\Security\Mfa;

/** Stateless RFC 6238 verifier. Replay prevention and throttling are caller obligations. */
final class TotpVerificationService
{
    public function verify(string $base32Secret, string $code, int $timestamp, int $window = 1): bool
    {
        if ($timestamp < 0 || $window < 0 || $window > 1 || preg_match('/^[0-9]{6}$/D', $code) !== 1) {
            return false;
        }
        $key = $this->decodeBase32($base32Secret);
        if ($key === null || strlen($key) < 10) {
            return false;
        }
        $counter = intdiv($timestamp, 30);
        for ($offset = -$window; $offset <= $window; ++$offset) {
            $step = $counter + $offset;
            if ($step < 0) {
                continue;
            }
            if (hash_equals($this->codeAt($key, $step), $code)) {
                return true;
            }
        }
        return false;
    }

    private function codeAt(string $key, int $step): string
    {
        $counter = pack('N2', ($step >> 32) & 0xffffffff, $step & 0xffffffff);
        $digest = hash_hmac('sha1', $counter, $key, true);
        $offset = ord($digest[19]) & 0x0f;
        $number = ((ord($digest[$offset]) & 0x7f) << 24)
            | ((ord($digest[$offset + 1]) & 0xff) << 16)
            | ((ord($digest[$offset + 2]) & 0xff) << 8)
            | (ord($digest[$offset + 3]) & 0xff);
        return str_pad((string) ($number % 1000000), 6, '0', STR_PAD_LEFT);
    }

    private function decodeBase32(string $secret): ?string
    {
        $secret = strtoupper($secret);
        if ($secret === '' || strlen($secret) > 128 || preg_match('/^[A-Z2-7]+$/D', $secret) !== 1) {
            return null;
        }
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = 0;
        $buffer = 0;
        $out = '';
        foreach (str_split($secret) as $char) {
            $value = strpos($alphabet, $char);
            if ($value === false) {
                return null;
            }
            $buffer = ($buffer << 5) | $value;
            $bits += 5;
            if ($bits >= 8) {
                $bits -= 8;
                $out .= chr(($buffer >> $bits) & 0xff);
                $buffer &= (1 << $bits) - 1;
            }
        }
        if ($bits > 0 && $buffer !== 0) {
            return null;
        }
        return $out;
    }
}
