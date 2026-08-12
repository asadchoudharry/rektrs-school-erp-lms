<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class StudentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $activeEnrollment = $this->resource->relationLoaded('enrollments')
            ? $this->resource->enrollments->firstWhere('status', 'active')
            : $this->resource->enrollments()->where('status', 'active')->latest('started_on')->first();
        $latestEnrollment = $this->resource->relationLoaded('enrollments')
            ? $this->resource->enrollments->first()
            : $this->resource->enrollments()->latest('started_on')->first();
        $guardians = $this->resource->relationLoaded('guardians')
            ? $this->resource->guardians
            : $this->resource->guardians()->orderByDesc('student_guardians.is_primary')->get();
        $household = $this->resource->relationLoaded('household')
            ? $this->resource->household
            : $this->resource->household()->first();

        return [
            'type' => 'students',
            'id' => $this->resource->getKey(),
            'attributes' => [
                'institution_id' => $this->resource->institution_id,
                'household_id' => $this->resource->household_id,
                'student_number' => $this->resource->student_number,
                'profile_version' => $this->resource->profile_version,
                'given_name' => $this->resource->given_name,
                'middle_name' => $this->resource->middle_name,
                'family_name' => $this->resource->family_name,
                'date_of_birth' => $this->resource->date_of_birth?->toDateString(),
                'gender' => $this->resource->gender,
                'email' => $this->resource->email_ciphertext,
                'phone' => $this->resource->phone_ciphertext,
                'admitted_on' => $this->resource->admitted_on?->toDateString(),
                'status' => $this->resource->status,
                'household' => $household === null ? null : [
                    'id' => $household->getKey(),
                    'number' => $household->household_number,
                    'name' => $household->display_name,
                    'primary_language' => $household->primary_language,
                    'profile_version' => $household->profile_version,
                ],
                'guardians' => $guardians->map(fn ($guardian): array => [
                    'id' => $guardian->getKey(),
                    'profile_version' => $guardian->profile_version,
                    'given_name' => $guardian->given_name,
                    'family_name' => $guardian->family_name,
                    'email' => $guardian->email_ciphertext,
                    'phone' => $guardian->phone_ciphertext,
                    'relationship' => $guardian->pivot?->relationship,
                    'is_primary' => (bool) ($guardian->pivot?->is_primary ?? false),
                    'has_financial_responsibility' => (bool) ($guardian->pivot?->has_financial_responsibility ?? false),
                    'can_pick_up' => (bool) ($guardian->pivot?->can_pick_up ?? false),
                ])->values(),
                'active_enrollment' => $activeEnrollment === null ? null : [
                    'id' => $activeEnrollment->getKey(),
                    'version' => $activeEnrollment->version,
                    'campus_id' => $activeEnrollment->campus_id,
                    'academic_session_id' => $activeEnrollment->academic_session_id,
                    'academic_section_id' => $activeEnrollment->academic_section_id,
                    'roll_number' => $activeEnrollment->roll_number,
                    'started_on' => $activeEnrollment->started_on?->toDateString(),
                ],
                'latest_enrollment' => $latestEnrollment === null ? null : [
                    'id' => $latestEnrollment->getKey(),
                    'version' => $latestEnrollment->version,
                    'campus_id' => $latestEnrollment->campus_id,
                    'academic_session_id' => $latestEnrollment->academic_session_id,
                    'academic_section_id' => $latestEnrollment->academic_section_id,
                    'roll_number' => $latestEnrollment->roll_number,
                    'status' => $latestEnrollment->status,
                    'started_on' => $latestEnrollment->started_on?->toDateString(),
                    'ended_on' => $latestEnrollment->ended_on?->toDateString(),
                ],
                'lifecycle_events' => $this->whenLoaded('lifecycleEvents', fn () => $this->resource->lifecycleEvents->map(fn ($event): array => [
                    'id' => $event->getKey(),
                    'type' => $event->event_type,
                    'reason' => $event->reason,
                    'occurred_at' => $event->occurred_at?->toIso8601String(),
                ])->values()),
            ],
        ];
    }
}
