<?php

namespace App\Domain\Authentication\Support;

use InvalidArgumentException;

final class TotpVerifier
{
    public function generateSecret(int $bytes = 20): string
    {
        if ($bytes < 20) {
            throw new InvalidArgumentException('A TOTP secret must contain at least 160 bits.');
        }

        return $this->base32Encode(random_bytes($bytes));
    }

    public function provisioningUri(string $secret, string $email, string $issuer): string
    {
        $label = rawurlencode($issuer.':'.$email);

        return sprintf(
            'otpauth://totp/%s?secret=%s&issuer=%s&algorithm=SHA1&digits=6&period=30',
            $label,
            $secret,
            rawurlencode($issuer),
        );
    }

    public function verify(string $secret, string $code, ?int $timestamp = null, int $window = 1): bool
    {
        return $this->matchedCounter($secret, $code, $timestamp, $window) !== null;
    }

    public function matchedCounter(
        string $secret,
        string $code,
        ?int $timestamp = null,
        int $window = 1,
    ): ?int
    {
        $normalizedCode = preg_replace('/\s+/', '', $code) ?? '';
        if (! preg_match('/^\d{6}$/', $normalizedCode)) {
            return null;
        }

        $timestamp ??= time();
        $counter = intdiv($timestamp, 30);

        for ($offset = -$window; $offset <= $window; $offset++) {
            if (hash_equals($this->codeAtCounter($secret, $counter + $offset), $normalizedCode)) {
                return $counter + $offset;
            }
        }

        return null;
    }

    public function codeAt(string $secret, int $timestamp): string
    {
        return $this->codeAtCounter($secret, intdiv($timestamp, 30));
    }

    private function codeAtCounter(string $secret, int $counter): string
    {
        $key = $this->base32Decode($secret);
        $counterBytes = pack('N2', intdiv($counter, 4_294_967_296), $counter % 4_294_967_296);
        $hash = hash_hmac('sha1', $counterBytes, $key, true);
        $offset = ord($hash[19]) & 0x0f;
        $binary = ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff);

        return str_pad((string) ($binary % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    private function base32Encode(string $bytes): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $buffer = 0;
        $bits = 0;
        $encoded = '';

        foreach (unpack('C*', $bytes) ?: [] as $byte) {
            $buffer = ($buffer << 8) | $byte;
            $bits += 8;

            while ($bits >= 5) {
                $bits -= 5;
                $encoded .= $alphabet[($buffer >> $bits) & 31];
            }
        }

        if ($bits > 0) {
            $encoded .= $alphabet[($buffer << (5 - $bits)) & 31];
        }

        return $encoded;
    }

    private function base32Decode(string $encoded): string
    {
        $alphabet = array_flip(str_split('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'));
        $normalized = strtoupper(preg_replace('/[\s=-]+/', '', $encoded) ?? '');
        if ($normalized === '') {
            throw new InvalidArgumentException('A TOTP secret is required.');
        }

        $buffer = 0;
        $bits = 0;
        $decoded = '';

        foreach (str_split($normalized) as $character) {
            if (! array_key_exists($character, $alphabet)) {
                throw new InvalidArgumentException('The TOTP secret is not valid Base32.');
            }

            $buffer = ($buffer << 5) | $alphabet[$character];
            $bits += 5;

            if ($bits >= 8) {
                $bits -= 8;
                $decoded .= chr(($buffer >> $bits) & 255);
            }
        }

        return $decoded;
    }
}
