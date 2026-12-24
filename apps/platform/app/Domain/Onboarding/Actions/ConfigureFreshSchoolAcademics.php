<?php

namespace App\Domain\Onboarding\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Onboarding\Support\FreshSchoolAcademicConfiguration;
use App\Domain\Onboarding\Support\FreshSchoolOwnerIdentity;
use App\Domain\Onboarding\Support\OnboardingEvidence;
use App\Domain\Onboarding\Support\OnboardingSteps;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ConfigureFreshSchoolAcademics
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * @param  array{session:array{code:string,name:string,starts_on:string,ends_on:string},program:array{code:string,name:string},classes:list<array{code:string,name:string,sections:list<array{code:string,name:string,capacity?:int|null}>}>}  $input
     * @return array{step:object,replayed:bool}
     */
    public function handle(User $actor, string $tenantId, array $input, bool $claimedOwnerSetup = false): array
    {
        if (! $claimedOwnerSetup) {
            Gate::forUser($actor)->authorize('platform.onboarding.manage');
        }
        abort_unless($tenantId === $this->context->tenantId(), 404);

        return DB::transaction(function () use ($actor, $tenantId, $input, $claimedOwnerSetup): array {
            if ($claimedOwnerSetup) {
                // This alternate entry is valid only for an invitation-claimed
                // owner under forced-RLS, never for ordinary tenant operations.
                $owner = DB::table('tenant_memberships')
                    ->where('tenant_id', $tenantId)
                    ->where('user_id', $actor->getKey())
                    ->where('role_key', 'tenant_owner')
                    ->where('status', 'pending_mfa')
                    ->whereNotNull('mfa_required_at')
                    ->exists();
                $run = DB::table('tenant_onboarding_runs')->where('tenant_id', $tenantId)->firstOrFail();
                abort_unless($owner && FreshSchoolOwnerIdentity::claimed($run), 403);
            }
            $run = DB::table('tenant_onboarding_runs')->where('tenant_id', $tenantId)
                ->lockForUpdate()->firstOrFail();
            $canConfigure = $run->data_setup_mode === 'fresh_start'
                && in_array($run->status, ['in_progress', 'ready_for_activation'], true);
            if (! $canConfigure) {
                throw ValidationException::withMessages([
                    'academic_setup' => 'Academic setup requires an onboarding fresh school.',
                ]);
            }
            $requestHash = OnboardingEvidence::checksum($input);
            $step = DB::table('tenant_onboarding_steps')->where('tenant_id', $tenantId)
                ->where('tenant_onboarding_run_id', $run->id)
                ->where('step_key', 'academic_setup')->lockForUpdate()->first();
            if ($step !== null) {
                $summary = json_decode((string) $step->evidence_summary, true);
                $sameRequest = is_array($summary) && ($summary['request_checksum'] ?? null) === $requestHash;
                $currentChecksum = OnboardingEvidence::checksum(FreshSchoolAcademicConfiguration::snapshot($tenantId));
                if (! $sameRequest || ! hash_equals((string) $step->evidence_checksum, $currentChecksum)) {
                    throw ValidationException::withMessages([
                        'academic_setup' => 'Academic setup differs from the locked school configuration. Refresh before retrying.',
                    ]);
                }

                return ['step' => $step, 'replayed' => true];
            }
            if (! FreshSchoolOwnerIdentity::claimed($run)) {
                throw ValidationException::withMessages([
                    'academic_setup' => 'Claim the verified school owner account before academic setup.',
                ]);
            }
            $institution = DB::table('institutions')->where('tenant_id', $tenantId)->first(['id', 'status']);
            $campus = DB::table('campuses')->where('tenant_id', $tenantId)->first(['id', 'institution_id', 'status']);
            $validCampus = $institution !== null && $campus !== null
                && $campus->institution_id === $institution->id
                && $institution->status === 'onboarding' && $campus->status === 'onboarding';
            if (! $validCampus) {
                throw ValidationException::withMessages([
                    'academic_setup' => 'A provisioned onboarding campus and institution are required.',
                ]);
            }
            foreach (['academic_sessions', 'academic_programs', 'academic_classes', 'academic_sections'] as $table) {
                if (DB::table($table)->where('tenant_id', $tenantId)->exists()) {
                    throw ValidationException::withMessages([
                        'academic_setup' => 'Existing academic records require a governed school change, not onboarding overwrite.',
                    ]);
                }
            }

            $now = now();
            $sessionId = (string) Str::uuid7();
            $programId = (string) Str::uuid7();
            DB::table('academic_sessions')->insert([
                'id' => $sessionId, 'tenant_id' => $tenantId,
                'institution_id' => $institution->id, 'campus_id' => $campus->id,
                'code' => $input['session']['code'], 'name' => $input['session']['name'],
                'starts_on' => $input['session']['starts_on'], 'ends_on' => $input['session']['ends_on'],
                'status' => 'active', 'is_current' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('academic_programs')->insert([
                'id' => $programId, 'tenant_id' => $tenantId,
                'institution_id' => $institution->id, 'code' => $input['program']['code'],
                'name' => $input['program']['name'], 'kind' => 'school',
                'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
            ]);
            foreach ($input['classes'] as $index => $class) {
                $classId = (string) Str::uuid7();
                DB::table('academic_classes')->insert([
                    'id' => $classId, 'tenant_id' => $tenantId,
                    'academic_program_id' => $programId, 'code' => $class['code'],
                    'name' => $class['name'], 'sequence' => $index + 1,
                    'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
                ]);
                foreach ($class['sections'] as $section) {
                    DB::table('academic_sections')->insert([
                        'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId,
                        'campus_id' => $campus->id, 'academic_class_id' => $classId,
                        'code' => $section['code'], 'name' => $section['name'],
                        'capacity' => $section['capacity'] ?? null,
                        'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }

            $snapshot = FreshSchoolAcademicConfiguration::snapshot($tenantId);
            $checksum = OnboardingEvidence::checksum($snapshot);
            $id = (string) Str::uuid7();
            DB::table('tenant_onboarding_steps')->insert([
                'id' => $id, 'tenant_id' => $tenantId, 'tenant_onboarding_run_id' => $run->id,
                'step_key' => 'academic_setup', 'status' => 'completed',
                'evidence_checksum' => $checksum,
                'evidence_summary' => json_encode([
                    'source' => 'native_academic_configuration',
                    'request_checksum' => $requestHash,
                    'class_count' => count($input['classes']),
                ], JSON_THROW_ON_ERROR),
                'completed_by_hash' => OnboardingEvidence::actorHash($actor),
                'completed_at' => $now, 'created_at' => $now,
            ]);
            $count = DB::table('tenant_onboarding_steps')->where('tenant_id', $tenantId)
                ->where('tenant_onboarding_run_id', $run->id)->where('status', 'completed')->count();
            DB::table('tenant_onboarding_runs')->where('id', $run->id)->update([
                'completed_step_count' => $count,
                'status' => $count === count(OnboardingSteps::FRESH_START) ? 'ready_for_activation' : 'in_progress',
                'updated_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenantId, 'actor_id' => $actor->getKey(),
                'action' => $claimedOwnerSetup ? 'school.owner.academics.configured' : 'platform.fresh_school.academics.configured',
                'aggregate_type' => 'academic_session', 'aggregate_id' => $sessionId,
                'after' => ['status' => 'configured', 'program_id' => $programId,
                    'class_count' => count($input['classes'])],
                'metadata' => ['configuration_checksum' => $checksum],
                'occurred_at' => now(),
            ]);

            return ['step' => DB::table('tenant_onboarding_steps')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }
}
