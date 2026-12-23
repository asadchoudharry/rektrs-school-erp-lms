<?php

namespace App\Domain\Intelligence\Providers;

use App\Domain\Intelligence\Contracts\EducationalAiProvider;
use RuntimeException;

final class OpenAiEducationalAssistant implements EducationalAiProvider
{
    public function generateSupportInsight(array $input): array
    {
        // A global key or a zero budget cannot prove that an external request is free.
        // Until a tenant-bound, non-billable provider is verified, never issue HTTP requests.
        throw new RuntimeException('No verified non-billable tenant AI provider is bound.');
    }
}
