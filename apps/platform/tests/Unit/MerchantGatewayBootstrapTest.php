<?php

use App\Domain\Finance\Models\PaymentGatewayProfile;
use App\Domain\Finance\Support\MerchantGatewayRegistry;
use App\Domain\Finance\Support\PaymentGatewayAdapterCatalog;
use Illuminate\Validation\ValidationException;

it('preserves the five payment providers', function (): void {
    expect(array_keys((new PaymentGatewayAdapterCatalog)->profiles()))
        ->toBe(['jazzcash', 'easypaisa', 'stripe', 'paypal', '2checkout']);
});

it('fails closed for unbound providers', function (string $provider): void {
    expect(fn () => (new MerchantGatewayRegistry)->adapter($provider))
        ->toThrow(ValidationException::class);
})->with(['jazzcash', 'easypaisa', 'stripe', 'paypal', '2checkout', 'unknown']);

it('does not serialize merchant credential references', function (): void {
    $profile = new PaymentGatewayProfile([
        'secret_reference' => 'synthetic-reference',
        'merchant_reference_hash' => str_repeat('a', 64),
        'encrypted_credentials' => 'placeholder-only',
    ]);

    expect($profile->toArray())->not->toHaveKeys(['secret_reference', 'merchant_reference_hash', 'encrypted_credentials']);
    expect(method_exists($profile, 'getEncryptedCredentialsAttribute'))->toBeFalse();
});
