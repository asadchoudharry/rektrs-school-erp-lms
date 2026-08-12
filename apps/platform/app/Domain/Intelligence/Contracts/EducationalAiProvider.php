<?php

namespace App\Domain\Intelligence\Contracts;

interface EducationalAiProvider
{
    /**
     * @param array{
     *   role:string,
     *   locale:string,
     *   question:string,
     *   aggregate_context:array<string, int>,
     *   evidence_references:list<string>
     * } $input
     * @return array{
     *   status:string,
     *   model:string,
     *   moderation_outcome:string,
     *   provider_request_id_hash:?string,
     *   response:array<string, mixed>|null,
     *   refusal_reason_code:?string
     * }
     */
    public function generateSupportInsight(array $input): array;
}
