<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class SubjectResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'type' => 'subjects',
            'id' => $this->resource->getKey(),
            'attributes' => [
                'code' => $this->resource->code,
                'name' => $this->resource->name,
                'subject_type' => $this->resource->subject_type,
                'status' => $this->resource->status,
            ],
        ];
    }
}
