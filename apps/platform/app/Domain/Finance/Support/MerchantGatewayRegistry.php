<?php

namespace App\Domain\Finance\Support;

use App\Domain\Finance\Contracts\MerchantGatewayAdapter;
use Illuminate\Validation\ValidationException;

final class MerchantGatewayRegistry
{
    /** @param array<string, MerchantGatewayAdapter> $adapters */
    public function __construct(private readonly array $adapters = []) {}

    public function adapter(string $provider): MerchantGatewayAdapter
    {
        (new PaymentGatewayAdapterCatalog)->profile($provider);

        return $this->adapters[$provider] ?? throw ValidationException::withMessages([
            'provider' => 'No accepted merchant adapter is configured.',
        ]);
    }
}
