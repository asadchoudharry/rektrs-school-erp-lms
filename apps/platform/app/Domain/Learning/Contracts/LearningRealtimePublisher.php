<?php

namespace App\Domain\Learning\Contracts;

use App\Domain\Learning\Models\LearningRealtimeEvent;

interface LearningRealtimePublisher
{
    /** @return array{provider_receipt_hash: string} */
    public function publish(LearningRealtimeEvent $event): array;
}
