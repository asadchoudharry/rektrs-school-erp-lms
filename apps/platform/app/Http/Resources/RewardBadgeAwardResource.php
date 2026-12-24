<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class RewardBadgeAwardResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'type' => 'reward_badge_awards', 'id' => $this->resource->getKey(),
            'attributes' => [
                'student_id' => $this->resource->student_id,
                'badge_definition_id' => $this->resource->badge_definition_id,
                'badge_name' => $this->resource->badgeDefinition?->name,
                'icon' => $this->resource->badgeDefinition?->icon,
                'reason' => $this->resource->reason,
                'awarded_at' => $this->resource->awarded_at->toIso8601String(),
            ],
        ];
    }
}
