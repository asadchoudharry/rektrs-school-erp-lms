<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class AcademicSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'type' => 'academic_sessions',
            'id' => $this->resource->getKey(),
            'attributes' => [
                'institution_id' => $this->resource->institution_id,
                'campus_id' => $this->resource->campus_id,
                'code' => $this->resource->code,
                'name' => $this->resource->name,
                'starts_on' => $this->resource->starts_on?->toDateString(),
                'ends_on' => $this->resource->ends_on?->toDateString(),
                'status' => $this->resource->status,
                'is_current' => $this->resource->is_current,
            ],
        ];
    }
}
