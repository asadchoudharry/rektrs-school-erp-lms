<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\PayrollBankExportJob;
use App\Domain\Operations\Models\PayrollRun;
use App\Jobs\Operations\RenderPayrollBankExport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class QueuePayrollBankExport
{
    /** @param array<string, mixed> $input
     * @return array{job:PayrollBankExportJob,replayed:bool}
     */
    public function handle(User $actor, PayrollRun $run, array $input): array
    {
        Gate::forUser($actor)->authorize('operations.payroll.exports.generate');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);
        if ($run->status !== 'approved') {
            throw ValidationException::withMessages(['run' => 'Only an approved payroll run may be exported.']);
        }
        if ((string) $run->prepared_by === (string) $actor->getKey()) {
            throw ValidationException::withMessages(['actor' => 'Payroll preparer cannot approve the bank export.']);
        }
        if ((string) $run->institution_id !== (string) $institutionId) {
            throw ValidationException::withMessages(['run' => 'Payroll run does not belong to the active institution.']);
        }

        return DB::transaction(function () use ($actor, $context, $input, $institutionId, $run): array {
            $existing = PayrollBankExportJob::query()
                ->where('export_key', $input['export_key'])
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return ['job' => $existing, 'replayed' => true];
            }
            $job = PayrollBankExportJob::query()->create([
                'institution_id' => $institutionId,
                'payroll_run_id' => $run->getKey(),
                'export_key' => $input['export_key'],
                'bank_profile_reference' => $input['bank_profile_reference'],
                'format' => $input['format'],
                'purpose' => $input['purpose'],
                'input_checksum' => $input['input_checksum'],
                'status' => 'queued',
                'expires_at' => now()->addHours(12),
                'requested_by' => $actor->getKey(),
                'approved_by' => $run->approved_by,
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'operations.payroll.bank_export_queued',
                'aggregate_type' => 'payroll_bank_export_job',
                'aggregate_id' => $job->getKey(),
                'after' => ['status' => 'queued', 'format' => $job->format, 'expires_at' => $job->expires_at],
                'metadata' => ['input_checksum' => $job->input_checksum, 'purpose' => $job->purpose],
                'occurred_at' => now(),
            ]);
            RenderPayrollBankExport::dispatch(
                $context->tenantId(),
                $institutionId,
                $context->campusId(),
                $job->getKey(),
            )->afterCommit();

            return ['job' => $job, 'replayed' => false];
        }, attempts: 3);
    }
}
