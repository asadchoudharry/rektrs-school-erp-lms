<?php

namespace App\Jobs\Runtime;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Runtime\Models\RuntimeProbeReceipt;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class RecordRuntimeProbe implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly string $tenantId,
        public readonly string $probeKey,
    ) {
        $this->onQueue('runtime');
    }

    public function handle(
        TenantContext $context,
        PostgresTenantScope $databaseScope,
    ): void {
        $context->initialize($this->tenantId);
        $databaseScope->activate($this->tenantId);

        try {
            RuntimeProbeReceipt::query()->create([
                'probe_key_hash' => hash('sha256', $this->probeKey),
                'status' => 'processed',
                'processed_at' => now(),
            ]);
        } finally {
            $databaseScope->clear();
            $context->clear();
        }
    }
}
