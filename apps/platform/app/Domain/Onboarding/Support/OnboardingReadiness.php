<?php

namespace App\Domain\Onboarding\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class OnboardingReadiness
{
    public static function assertReady(object $run): void
    {
        $required = OnboardingSteps::requiredFor($run->data_setup_mode);
        $stored = json_decode($run->required_steps, true, flags: JSON_THROW_ON_ERROR);
        $completed = DB::table('tenant_onboarding_steps')->where('tenant_id', $run->tenant_id)
            ->where('tenant_onboarding_run_id', $run->id)->where('status', 'completed')->pluck('step_key')->all();
        if ($stored !== $required || count($completed) !== count($required)
            || array_diff($required, $completed) !== [] || (int) $run->blocking_item_count !== 0) {
            throw ValidationException::withMessages([
                'activation' => 'Every required setup step and zero blockers are required for activation.',
            ]);
        }
        if ($run->data_setup_mode === 'fresh_start') {
            if (! FreshSchoolOwnerIdentity::claimed($run)) {
                throw ValidationException::withMessages(['activation' => 'A verified, claimed school owner account and membership are required.']);
            }
            $academic = DB::table('tenant_onboarding_steps')->where('tenant_id', $run->tenant_id)
                ->where('tenant_onboarding_run_id', $run->id)->where('step_key', 'academic_setup')->first();
            $academicChecksum = OnboardingEvidence::checksum(
                FreshSchoolAcademicConfiguration::snapshot((string) $run->tenant_id),
            );
            if ($academic === null || ! hash_equals((string) $academic->evidence_checksum, $academicChecksum)) {
                throw ValidationException::withMessages([
                    'activation' => 'Real academic configuration evidence has changed.',
                ]);
            }
            $launch = DB::table('tenant_onboarding_steps')->where('tenant_id', $run->tenant_id)
                ->where('tenant_onboarding_run_id', $run->id)->where('step_key', 'launch_readiness')->first();
            $launchChecksum = OnboardingEvidence::checksum(FreshSchoolLaunchReadiness::snapshot($run));
            if ($launch === null || ! hash_equals((string) $launch->evidence_checksum, $launchChecksum)) {
                throw ValidationException::withMessages([
                    'activation' => 'Current launch preflight does not match persisted evidence.',
                ]);
            }
            $evidence = FreshSchoolDatabase::evidence($run->tenant_id);
            $recorded = DB::table('tenant_onboarding_steps')->where('tenant_id', $run->tenant_id)
                ->where('tenant_onboarding_run_id', $run->id)->where('step_key', 'fresh_database')->first();
            if ($recorded === null || $recorded->evidence_checksum !== OnboardingEvidence::checksum($evidence)) {
                throw ValidationException::withMessages(['activation' => 'Verified empty database evidence is required.']);
            }
        } elseif (! DB::table('tenant_import_plans')->where('tenant_id', $run->tenant_id)
            ->where('tenant_onboarding_run_id', $run->id)->where('status', 'approved')->exists()) {
            throw ValidationException::withMessages([
                'activation' => 'All seven steps, an approved import plan and zero blockers are required for legacy runs.',
            ]);
        }
    }
}
