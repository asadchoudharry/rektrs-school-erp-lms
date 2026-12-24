<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class SubjectOfferingResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'type' => 'subject_offerings',
            'id' => $this->resource->getKey(),
            'attributes' => [
                'academic_session_id' => $this->resource->academic_session_id,
                'academic_section_id' => $this->resource->academic_section_id,
                'section_code' => $this->resource->academicSection?->code,
                'section_name' => $this->resource->academicSection?->name,
                'class_name' => $this->resource->academicSection?->academicClass?->name,
                'subject_id' => $this->resource->subject_id,
                'credits' => $this->resource->credits,
                'status' => $this->resource->status,
                'subject' => new SubjectResource($this->whenLoaded('subject')),
            ],
        ];
    }
}
