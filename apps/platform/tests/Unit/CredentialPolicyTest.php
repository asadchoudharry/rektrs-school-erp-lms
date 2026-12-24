<?php

use App\Domain\Authentication\Support\CredentialPolicy;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

it('accepts a long mixed credential that excludes identity fragments', function (): void {
    (new CredentialPolicy)->validate(
        'Violet!Orbit-5729',
        'Abdul Wahab',
        'owner@example.test',
    );

    expect(true)->toBeTrue();
});

it('rejects short weak or identity-derived bootstrap passwords', function (string $password): void {
    expect(fn () => (new CredentialPolicy)->validate(
        $password,
        'Abdul Wahab',
        'owner@example.test',
    ))->toThrow(ValidationException::class);
})->with([
    'too short' => 'Aa!123456',
    'no symbol' => 'VioletOrbit57290',
    'identity fragment' => 'Owner!Orbit-5729',
]);
