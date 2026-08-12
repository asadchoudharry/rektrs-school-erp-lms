<?php

use App\Domain\Authentication\Support\TotpVerifier;

it('matches the RFC 6238 SHA1 vector and rejects malformed challenges', function (): void {
    $totp = new TotpVerifier;
    $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    expect($totp->codeAt($secret, 59))->toBe('287082')
        ->and($totp->verify($secret, '287082', 59, 0))->toBeTrue()
        ->and($totp->matchedCounter($secret, '287082', 59, 0))->toBe(1)
        ->and($totp->verify($secret, '287081', 59, 0))->toBeFalse()
        ->and($totp->verify($secret, 'not-a-code', 59, 0))->toBeFalse();
});

it('generates a 160-bit Base32 secret and a standards-compatible provisioning URI', function (): void {
    $totp = new TotpVerifier;
    $secret = $totp->generateSecret();
    $uri = $totp->provisioningUri($secret, 'owner@example.test', 'School ERP');

    expect($secret)->toMatch('/^[A-Z2-7]{32}$/')
        ->and($uri)->toStartWith('otpauth://totp/')
        ->and($uri)->toContain('algorithm=SHA1')
        ->and($uri)->toContain('digits=6')
        ->and($uri)->toContain('period=30');
});
