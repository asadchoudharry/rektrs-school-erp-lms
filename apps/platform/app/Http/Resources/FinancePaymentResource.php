<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class FinancePaymentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'family_account_id' => $this->family_account_id,
            'receipt_number' => $this->receipt_number,
            'provider' => $this->provider,
            'provider_reference' => $this->provider_reference,
            'channel' => $this->channel,
            'currency' => $this->currency,
            'amount_minor' => $this->amount_minor,
            'unallocated_minor' => $this->unallocated_minor,
            'status' => $this->status,
            'received_at' => $this->received_at,
            'allocations' => $this->whenLoaded('allocations'),
        ];
    }
}
