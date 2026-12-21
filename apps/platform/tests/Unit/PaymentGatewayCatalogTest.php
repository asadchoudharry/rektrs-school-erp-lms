<?php

use App\Domain\Finance\Support\PaymentGatewayAdapterCatalog;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

it('rejects an unsupported payment provider', function (): void {
    expect(fn () => (new PaymentGatewayAdapterCatalog)->profile('unsupported-provider'))
        ->toThrow(ValidationException::class);
});

it('normalizes provider selection without changing supported capabilities', function (): void {
    $catalog = new PaymentGatewayAdapterCatalog;

    expect($catalog->profile('STRIPE'))->toBe($catalog->profile('stripe'));
});
