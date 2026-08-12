<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ExamResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'type' => 'exams',
            'id' => $this->resource->getKey(),
            'attributes' => [
                'name' => $this->resource->name,
                'code' => $this->resource->code,
                'exam_type' => $this->resource->exam_type,
                'status' => $this->resource->status,
                'starts_on' => $this->resource->starts_on?->toDateString(),
                'ends_on' => $this->resource->ends_on?->toDateString(),
                'marks_locked_at' => $this->resource->marks_locked_at?->toIso8601String(),
                'approved_at' => $this->resource->approved_at?->toIso8601String(),
                'published_at' => $this->resource->published_at?->toIso8601String(),
            ],
        ];
    }
}
