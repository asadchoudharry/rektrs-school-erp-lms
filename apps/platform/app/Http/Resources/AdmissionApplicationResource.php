<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class AdmissionApplicationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'application_number' => $this->application_number,
            'applicant_name' => $this->applicant_name,
            'date_of_birth' => $this->date_of_birth?->toDateString(),
            'guardian_name' => $this->guardian_name,
            'source' => $this->source,
            'status' => $this->status,
            'score_basis_points' => $this->score_basis_points,
            'document_checklist' => $this->document_checklist,
            'submitted_at' => $this->submitted_at,
            'decided_at' => $this->decided_at,
        ];
    }
}
