<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\RecruitmentApplication;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CreateRecruitmentApplication
{
    /** @param array<string, mixed> $input
     * @return array{application:RecruitmentApplication,replayed:bool}
     */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('operations.recruitment.manage');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);

        return DB::transaction(function () use ($actor, $context, $input, $institutionId): array {
            $existing = RecruitmentApplication::query()
                ->where('application_key', $input['application_key'])
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if (
                    ! hash_equals((string) $existing->candidate_reference_hash, (string) $input['candidate_reference_hash'])
                    || ! hash_equals((string) $existing->document_bundle_checksum, (string) $input['document_bundle_checksum'])
                ) {
                    throw ValidationException::withMessages([
                        'application_key' => 'Recruitment identity was replayed with different candidate evidence.',
                    ]);
                }

                return ['application' => $existing, 'replayed' => true];
            }

            $application = RecruitmentApplication::query()->create([
                'institution_id' => $institutionId,
                'campus_id' => $context->campusId(),
                'application_key' => $input['application_key'],
                'candidate_reference_hash' => $input['candidate_reference_hash'],
                'vacancy_code' => $input['vacancy_code'],
                'stage' => 'screening',
                'document_bundle_checksum' => $input['document_bundle_checksum'],
                'status' => 'active',
                'created_by' => $actor->getKey(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'operations.recruitment.application_created',
                'aggregate_type' => 'recruitment_application',
                'aggregate_id' => $application->getKey(),
                'after' => ['stage' => 'screening', 'vacancy_code' => $application->vacancy_code],
                'metadata' => ['document_bundle_checksum' => $application->document_bundle_checksum],
                'occurred_at' => now(),
            ]);

            return ['application' => $application, 'replayed' => false];
        }, attempts: 3);
    }
}
