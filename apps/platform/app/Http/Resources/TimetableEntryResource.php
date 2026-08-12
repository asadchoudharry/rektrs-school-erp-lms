<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TimetableEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'type' => 'timetable_entries',
            'id' => $this->resource->getKey(),
            'attributes' => [
                'academic_session_id' => $this->resource->academic_session_id,
                'academic_section_id' => $this->resource->academic_section_id,
                'subject_offering_id' => $this->resource->subject_offering_id,
                'teacher_membership_id' => $this->resource->teacher_membership_id,
                'room_code' => $this->resource->room_code,
                'weekday' => $this->resource->weekday,
                'starts_at' => $this->resource->starts_at,
                'ends_at' => $this->resource->ends_at,
                'status' => $this->resource->status,
                'version' => $this->resource->version,
            ],
        ];
    }
}
