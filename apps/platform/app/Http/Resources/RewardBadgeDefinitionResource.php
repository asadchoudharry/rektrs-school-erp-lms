<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class RewardBadgeDefinitionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'type' => 'reward_badge_definitions',
            'id' => $this->resource->getKey(),
            'attributes' => [
                'name' => $this->resource->name,
                'icon' => $this->resource->icon,
                'criteria' => $this->resource->criteria,
            ],
        ];
    }
}
