<?php

namespace App\Domain\Onboarding\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class FreshSchoolSetupStatus
{
    /**
     * Read only while the selected tenant's PostgreSQL RLS scope is active.
     *
     * @return array<string,mixed>|null
     */
    public static function read(User $actor, object $run): ?array
    {
        if ($run->data_setup_mode !== 'fresh_start') {
            return null;
        }

        $activated = $run->status === 'activated';
        $completed = DB::table('tenant_onboarding_steps')->where('tenant_id', $run->tenant_id)
            ->where('tenant_onboarding_run_id', $run->id)->where('status', 'completed')->pluck('step_key')->all();
        $ready = false;
        $emptyVerified = null;
        if (! $activated) {
            try {
                $evidence = FreshSchoolDatabase::evidence($run->tenant_id);
                $checksum = DB::table('tenant_onboarding_steps')->where('tenant_id', $run->tenant_id)
                    ->where('tenant_onboarding_run_id', $run->id)->where('step_key', 'fresh_database')
                    ->value('evidence_checksum');
                $emptyVerified = $checksum === OnboardingEvidence::checksum($evidence);
            } catch (ValidationException) {
                $emptyVerified = false;
            }
            try {
                OnboardingReadiness::assertReady($run);
                $ready = true;
            } catch (ValidationException) {
                // Expose a bounded state, never internal evidence or personal records.
            }
        }

        $ownerClaimed = FreshSchoolOwnerIdentity::claimed($run);
        $academicConfiguration = null;
        $academicIntegrity = null;
        if (! $activated && in_array('academic_setup', $completed, true)) {
            $academicIntegrity = false;
            try {
                $snapshot = FreshSchoolAcademicConfiguration::snapshot((string) $run->tenant_id);
                $checksum = DB::table('tenant_onboarding_steps')->where('tenant_id', $run->tenant_id)
                    ->where('tenant_onboarding_run_id', $run->id)->where('step_key', 'academic_setup')
                    ->value('evidence_checksum');
                if (is_string($checksum) && hash_equals($checksum, OnboardingEvidence::checksum($snapshot))) {
                    $academicIntegrity = true;
                    $academicConfiguration = FreshSchoolAcademicConfiguration::summary($snapshot);
                }
            } catch (ValidationException) {
                // Return a bounded integrity state, never raw evidence or database rows.
            }
        }

        $canManage = Gate::forUser($actor)->allows('platform.onboarding.manage');
        $canApprove = Gate::forUser($actor)->allows('platform.onboarding.approve');
        $requests = DB::table('tenant_activation_requests')->where('tenant_id', $run->tenant_id)
            ->where('tenant_onboarding_run_id', $run->id)
            ->select(['id', 'status', 'requested_at', 'approved_at'])
            ->selectRaw('CASE WHEN requested_by_hash = ? THEN 1 ELSE 0 END AS is_requester', [
                OnboardingEvidence::actorHashForTenant($actor, $run->tenant_id),
            ])->orderByDesc('requested_at')->orderByDesc('id')->limit(5)->get();
        $pending = DB::table('tenant_activation_requests')->where('tenant_id', $run->tenant_id)
            ->where('tenant_onboarding_run_id', $run->id)->where('status', 'pending_approval')->exists();

        return [
            'owner_claimed' => $ownerClaimed,
            'academic_configuration' => $academicConfiguration,
            'academic_integrity' => $academicIntegrity,
            'can_configure_academics' => ! $activated && $canManage && $ownerClaimed
                && ! in_array('academic_setup', $completed, true),
            'can_verify_launch' => ! $activated && $canManage && $academicIntegrity === true
                && ! in_array('launch_readiness', $completed, true),
            'required_steps' => OnboardingSteps::requiredFor('fresh_start'),
            'completed_steps' => $completed,
            'activated' => $activated,
            'empty_database_verified' => $emptyVerified,
            'activation_ready' => $ready,
            'recordable_steps' => [],
            'can_invite_owner' => ! $activated && $canManage && ! in_array('owner_identity', $completed, true),
            'can_request_activation' => ! $activated && $ready && $canManage && ! $pending,
            'activation_requests' => $requests->map(function (object $row) use ($canApprove, $ready): array {
                $isRequester = (int) $row->is_requester === 1;

                return [
                    'id' => (string) $row->id,
                    'status' => (string) $row->status,
                    'requested_at' => $row->requested_at,
                    'approved_at' => $row->approved_at,
                    'can_approve' => $canApprove && $ready && ! $isRequester && $row->status === 'pending_approval',
                ];
            })->values()->all(),
        ];
    }
}
