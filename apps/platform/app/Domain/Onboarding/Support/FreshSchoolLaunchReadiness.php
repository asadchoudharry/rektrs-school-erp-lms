<?php

namespace App\Domain\Onboarding\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FreshSchoolLaunchReadiness
{
    /** @return array<string, mixed> */
    public static function snapshot(object $run): array
    {
        if ($run->data_setup_mode !== 'fresh_start' || (int) $run->blocking_item_count !== 0
            || ! FreshSchoolOwnerIdentity::claimed($run)) {
            throw ValidationException::withMessages([
                'launch_readiness' => 'A real owner claim and zero onboarding blockers are required.',
            ]);
        }
        $tenantId = (string) $run->tenant_id;
        $configurationChecksum = DB::table('tenant_onboarding_runs')
            ->where('tenant_id', $tenantId)->where('id', $run->id)
            ->value('configuration_checksum');
        if (! is_string($configurationChecksum) || preg_match('/^[a-f0-9]{64}$/', $configurationChecksum) !== 1) {
            throw ValidationException::withMessages([
                'launch_readiness' => 'The onboarding configuration fingerprint is unavailable.',
            ]);
        }
        $academic = FreshSchoolAcademicConfiguration::snapshot($tenantId);
        $academicChecksum = OnboardingEvidence::checksum($academic);
        $emptyChecksum = OnboardingEvidence::checksum(FreshSchoolDatabase::evidence($tenantId));
        foreach (['academic_setup' => $academicChecksum, 'fresh_database' => $emptyChecksum] as $key => $expected) {
            $actual = DB::table('tenant_onboarding_steps')->where('tenant_id', $tenantId)
                ->where('tenant_onboarding_run_id', $run->id)->where('step_key', $key)
                ->where('status', 'completed')->value('evidence_checksum');
            if (! is_string($actual) || ! hash_equals($actual, $expected)) {
                throw ValidationException::withMessages([
                    'launch_readiness' => 'Persisted setup evidence no longer matches the current school database.',
                ]);
            }
        }
        $tenant = DB::table('tenants')->where('id', $tenantId)->first(['status', 'plan_id', 'currency', 'locale']);
        $subscription = DB::table('subscriptions')->where('tenant_id', $tenantId)->first(['plan_id', 'status']);
        if ($tenant === null || $tenant->status !== 'onboarding'
            || $subscription === null || $subscription->plan_id !== $tenant->plan_id
            || ! in_array($subscription->status, ['trialing', 'active'], true)) {
            throw ValidationException::withMessages(['launch_readiness' => 'School and subscription are not ready for activation.']);
        }
        $entitlements = DB::table('feature_entitlements')->where('tenant_id', $tenantId)
            ->orderBy('feature_key')->get(['feature_key', 'enabled'])
            ->map(static fn (object $row): array => [
                'feature' => (string) $row->feature_key, 'enabled' => (bool) $row->enabled,
            ])->all();

        return [
            'tenant_id' => $tenantId,
            'configuration_checksum' => $configurationChecksum,
            'academic_checksum' => $academicChecksum, 'fresh_database_checksum' => $emptyChecksum,
            'owner_identity_checksum' => (string) DB::table('tenant_onboarding_steps')
                ->where('tenant_id', $tenantId)->where('tenant_onboarding_run_id', $run->id)
                ->where('step_key', 'owner_identity')->value('evidence_checksum'),
            'plan_id' => (string) $tenant->plan_id, 'subscription_status' => (string) $subscription->status,
            'currency' => (string) $tenant->currency, 'locale' => (string) $tenant->locale,
            'entitlements' => $entitlements,
        ];
    }
}
