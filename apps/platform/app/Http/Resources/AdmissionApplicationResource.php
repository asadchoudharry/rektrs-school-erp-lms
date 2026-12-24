<?php

namespace App\Http\Resources;

use App\Domain\Admissions\Models\AdmissionApplication;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class AdmissionApplicationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var AdmissionApplication $application */
        $application = $this->resource;

        return [
            'id' => $application->id,
            'application_number' => $application->application_number,
            'applicant_name' => $application->applicant_name,
            'date_of_birth' => $application->date_of_birth?->toDateString(),
            'guardian_name' => $application->guardian_name,
            'source' => $application->source,
            'status' => $application->status,
            'score_basis_points' => $application->score_basis_points,
            'document_checklist' => $application->document_checklist,
            'submitted_at' => $application->submitted_at,
            'decided_at' => $application->decided_at,
        ];
    }
}
