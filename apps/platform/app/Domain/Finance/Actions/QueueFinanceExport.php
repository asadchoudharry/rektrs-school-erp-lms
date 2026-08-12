<?php

namespace App\Domain\Finance\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Finance\Models\FinanceExportJob;
use App\Jobs\Finance\RenderFinanceExport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class QueueFinanceExport
{
    /** @param array<string, mixed> $input */
    public function handle(User $actor, array $input): FinanceExportJob
    {
        Gate::forUser($actor)->authorize('finance.exports.generate');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);

        if (trim((string) $input['purpose']) === '') {
            throw ValidationException::withMessages(['purpose' => 'An export purpose is required.']);
        }

        return DB::transaction(function () use ($actor, $context, $input, $institutionId): FinanceExportJob {
            $job = FinanceExportJob::query()->create([
                'institution_id' => $institutionId,
                'campus_id' => $context->campusId(),
                'export_type' => $input['export_type'],
                'format' => $input['format'],
                'purpose' => $input['purpose'],
                'filters' => $input['filters'] ?? [],
                'status' => 'queued',
                'expires_at' => now()->addHours(24),
                'requested_by' => $actor->getKey(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'finance.export.queued',
                'aggregate_type' => 'finance_export_job',
                'aggregate_id' => $job->getKey(),
                'after' => [
                    'export_type' => $job->export_type,
                    'format' => $job->format,
                    'status' => $job->status,
                    'expires_at' => $job->expires_at?->toIso8601String(),
                ],
                'metadata' => ['purpose' => $job->purpose],
                'occurred_at' => now(),
            ]);

            RenderFinanceExport::dispatch(
                $context->tenantId(),
                $institutionId,
                $context->campusId(),
                $job->getKey(),
            )->afterCommit();

            return $job;
        }, attempts: 3);
    }
}
