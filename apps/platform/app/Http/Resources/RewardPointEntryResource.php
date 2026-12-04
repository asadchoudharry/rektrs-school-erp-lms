<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class RewardPointEntryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'type' => 'reward_point_entries',
            'id' => $this->resource->getKey(),
            'attributes' => [
                'student_id' => $this->resource->student_id,
                'academic_session_id' => $this->resource->academic_session_id,
                'campus_id' => $this->resource->campus_id,
                'points_delta' => $this->resource->points_delta,
                'reason' => $this->resource->reason,
                'created_at' => $this->resource->created_at->toIso8601String(),
            ],
        ];
    }
}
