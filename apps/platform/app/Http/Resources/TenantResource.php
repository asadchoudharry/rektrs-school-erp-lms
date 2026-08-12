<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TenantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'type' => 'tenants',
            'id' => $this->resource->getKey(),
            'attributes' => [
                'slug' => $this->resource->slug,
                'legal_name' => $this->resource->legal_name,
                'status' => $this->resource->status,
                'data_region' => $this->resource->data_region,
                'currency' => $this->resource->currency,
                'locale' => $this->resource->locale,
                'timezone' => $this->resource->timezone,
                'trial_ends_at' => $this->resource->trial_ends_at?->toAtomString(),
            ],
        ];
    }
}

