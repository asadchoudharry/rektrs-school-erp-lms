<?php

namespace App\Console\Commands;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Runtime\Models\RuntimeProbeReceipt;
use App\Jobs\Runtime\RecordRuntimeProbe;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class VerifyRuntimeWorker extends Command
{
    protected $signature = 'runtime:worker-probe
        {tenant : Synthetic tenant UUID used only for the runtime acceptance probe}
        {probe : Unique non-secret probe key}
        {--dispatch : Dispatch the probe to the persistent runtime queue}
        {--wait=30 : Seconds to wait for the persistent worker receipt}';

    protected $description = 'Dispatch or verify a tenant-scoped persistent-worker acceptance probe.';

    public function handle(
        TenantContext $context,
        PostgresTenantScope $databaseScope,
    ): int {
        $tenantId = (string) $this->argument('tenant');
        $probeKey = (string) $this->argument('probe');

        if (! Str::isUuid($tenantId) || strlen($probeKey) < 16 || strlen($probeKey) > 180) {
            $this->error('A valid tenant UUID and a 16-180 character probe key are required.');

            return self::INVALID;
        }

        if ($this->option('dispatch')) {
            RecordRuntimeProbe::dispatch($tenantId, $probeKey);
            $this->line('worker-probe|dispatched|'.hash('sha256', $probeKey));

            return self::SUCCESS;
        }

        $waitSeconds = max(1, min(120, (int) $this->option('wait')));
        $deadline = microtime(true) + $waitSeconds;

        $context->initialize($tenantId);
        $databaseScope->activate($tenantId);

        try {
            do {
                if (RuntimeProbeReceipt::query()
                    ->where('probe_key_hash', hash('sha256', $probeKey))
                    ->where('status', 'processed')
                    ->exists()) {
                    $this->line('worker-probe|processed|'.hash('sha256', $probeKey));

                    return self::SUCCESS;
                }

                usleep(250_000);
            } while (microtime(true) < $deadline);
        } finally {
            $databaseScope->clear();
            $context->clear();
        }

        $this->error('The persistent worker did not record the probe before the deadline.');

        return self::FAILURE;
    }
}
