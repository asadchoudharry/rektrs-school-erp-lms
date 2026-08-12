<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class AttendanceRegisterResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'type' => 'attendance_registers',
            'id' => $this->resource->getKey(),
            'attributes' => [
                'academic_session_id' => $this->resource->academic_session_id,
                'academic_section_id' => $this->resource->academic_section_id,
                'subject_offering_id' => $this->resource->subject_offering_id,
                'attendance_on' => $this->resource->attendance_on?->toDateString(),
                'scope' => $this->resource->scope,
                'status' => $this->resource->status,
                'counts' => [
                    'present' => $this->resource->present_count,
                    'absent' => $this->resource->absent_count,
                    'late' => $this->resource->late_count,
                    'excused' => $this->resource->excused_count,
                ],
                'entries' => $this->whenLoaded(
                    'entries',
                    fn (): array => $this->resource->entries
                        ->map(fn ($entry): array => [
                            'enrollment_id' => $entry->enrollment_id,
                            'status' => $entry->status,
                            'source' => $entry->source,
                            'late_minutes' => $entry->late_minutes,
                        ])
                        ->all(),
                ),
            ],
        ];
    }
}
