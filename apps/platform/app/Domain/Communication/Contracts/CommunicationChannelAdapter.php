<?php

namespace App\Domain\Communication\Contracts;

use App\Domain\Communication\Models\CommunicationDelivery;

interface CommunicationChannelAdapter
{
    /** @return array{provider: string, provider_message_id_hash: string} */
    public function deliver(CommunicationDelivery $delivery): array;
}
