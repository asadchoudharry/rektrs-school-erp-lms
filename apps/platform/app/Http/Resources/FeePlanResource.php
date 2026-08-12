<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class FeePlanResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'currency' => $this->currency,
            'billing_frequency' => $this->billing_frequency,
            'status' => $this->status,
            'version' => $this->version,
            'published_at' => $this->published_at,
            'lines' => $this->whenLoaded('lines'),
        ];
    }
}
