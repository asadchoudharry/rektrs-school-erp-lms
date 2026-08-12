<?php

namespace App\Http\Resources;

use App\Domain\Admissions\Models\AdmissionApplication;
use App\Domain\Admissions\Models\AdmissionEnrollmentConversion;
use App\Domain\Finance\Models\FamilyAccount;
use App\Domain\Sis\Models\Enrollment;
use App\Domain\Sis\Models\Guardian;
use App\Domain\Sis\Models\Household;
use App\Domain\Sis\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class AdmissionEnrollmentConversionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var array{conversion:AdmissionEnrollmentConversion,application:AdmissionApplication,household:Household,guardian:Guardian,student:Student,enrollment:Enrollment,family_account:FamilyAccount,replayed:bool} $result */
        $result = $this->resource;

        return [
            'type' => 'admission_enrollment_conversions',
            'id' => $result['conversion']->getKey(),
            'attributes' => [
                'application_id' => $result['application']->getKey(),
                'application_number' => $result['application']->application_number,
                'application_status' => $result['application']->status,
                'household_id' => $result['household']->getKey(),
                'household_number' => $result['household']->household_number,
                'guardian_id' => $result['guardian']->getKey(),
                'student_id' => $result['student']->getKey(),
                'student_number' => $result['student']->student_number,
                'enrollment_id' => $result['enrollment']->getKey(),
                'academic_session_id' => $result['enrollment']->academic_session_id,
                'academic_section_id' => $result['enrollment']->academic_section_id,
                'family_account_id' => $result['family_account']->getKey(),
                'family_account_number' => $result['family_account']->account_number,
                'currency' => $result['family_account']->currency,
                'converted_at' => $result['conversion']->converted_at,
            ],
        ];
    }
}
