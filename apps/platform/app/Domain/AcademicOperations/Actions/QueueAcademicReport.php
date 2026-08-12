<?php

namespace App\Domain\AcademicOperations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\AcademicOperations\Models\AcademicReportJob;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Jobs\AcademicOperations\RenderAcademicReport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class QueueAcademicReport
{
    /** @param array<string, mixed> $input */
    public function handle(User $actor, array $input): AcademicReportJob
    {
        Gate::forUser($actor)->authorize('academic_reports.export');

        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);

        if (trim($input['purpose']) === '') {
            throw ValidationException::withMessages(['purpose' => 'An export purpose is required.']);
        }

        return DB::transaction(function () use ($actor, $context, $input, $institutionId): AcademicReportJob {
            $job = AcademicReportJob::query()->create([
                'institution_id' => $institutionId,
                'campus_id' => $context->campusId(),
                'report_type' => $input['report_type'],
                'format' => $input['format'],
                'purpose' => $input['purpose'],
                'filters' => $input['filters'],
                'status' => 'queued',
                'expires_at' => now()->addHours(24),
                'requested_by' => $actor->getKey(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'academic_report.queued',
                'aggregate_type' => 'academic_report_job',
                'aggregate_id' => $job->getKey(),
                'after' => [
                    'report_type' => $job->report_type,
                    'format' => $job->format,
                    'status' => $job->status,
                    'expires_at' => $job->expires_at?->toIso8601String(),
                ],
                'metadata' => ['purpose' => $job->purpose],
                'occurred_at' => now(),
            ]);

            RenderAcademicReport::dispatch(
                $context->tenantId(),
                $institutionId,
                $context->campusId(),
                $job->getKey(),
            )->afterCommit();

            return $job;
        }, attempts: 3);
    }
}
