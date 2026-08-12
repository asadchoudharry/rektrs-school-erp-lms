<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class FinanceDocumentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'family_account_id' => $this->family_account_id,
            'student_id' => $this->student_id,
            'document_number' => $this->document_number,
            'document_type' => $this->document_type,
            'currency' => $this->currency,
            'total_minor' => $this->total_minor,
            'open_minor' => $this->open_minor,
            'status' => $this->status,
            'issued_on' => $this->issued_on,
            'due_on' => $this->due_on,
            'lines' => $this->whenLoaded('lines'),
        ];
    }
}
