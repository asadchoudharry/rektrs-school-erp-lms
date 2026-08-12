<?php

namespace App\Domain\Communication\Contracts;

use App\Domain\Communication\Models\CommunicationCampaign;

interface CommunicationAudienceResolver
{
    /**
     * Resolve authorized recipients without returning raw destinations.
     *
     * @return iterable<array{
     *   recipient_type:string,
     *   recipient_id:string,
     *   channel:string,
     *   destination_hash:string,
     *   scheduled_for:string
     * }>
     */
    public function resolve(CommunicationCampaign $campaign): iterable;
}
