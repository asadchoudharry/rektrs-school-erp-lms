<?php

namespace App\Domain\Communication\Contracts;

interface CommunicationChannelAdapterRegistry
{
    public function forChannel(string $channel): CommunicationChannelAdapter;
}
