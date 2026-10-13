<?php

namespace App\Domain\ControlPlane\Actions;

use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\ControlPlane\Models\Campus;
use App\Domain\ControlPlane\Models\FeatureEntitlement;
use App\Domain\ControlPlane\Models\Institution;
use App\Domain\ControlPlane\Models\Plan;
use App\Domain\ControlPlane\Models\Subscription;
use App\Domain\ControlPlane\Models\Tenant;
use App\Domain\Onboarding\Support\FreshSchoolDatabase;
use App\Domain\Onboarding\Support\OnboardingEvidence;
use App\Domain\Onboarding\Support\OnboardingSteps;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ProvisionTenant
{
    public function __construct(
        private readonly PostgresTenantScope $databaseScope,
    ) {}

    /**
     * @param array{
     *   legal_name:string,
     *   slug:string,
     *   plan_code:string,
     *   data_region:string,
     *   currency:string,
     *   locale:string,
     *   timezone:string,
     *   institution_name:string,
     *   campus_name:string,
     *   campus_code:string,
     *   owner_email:string
     * } $input
     * @return array{tenant:Tenant,replayed:bool}
     *
     * @throws AuthorizationException
     */
    public function handle(User $actor, array $input, string $idempotencyKey): array
    {
        Gate::forUser($actor)->authorize('platform.tenants.create');

        try {
            return DB::transaction(function () use ($actor, $input, $idempotencyKey): array {
                $existing = DB::table('idempotency_keys')
                    ->where('scope', 'platform.tenant.provision')
                    ->where('key_hash', hash('sha256', $idempotencyKey))
                    ->lockForUpdate()
                    ->first();

                if ($existing?->resource_id) {
                    return [
                        'tenant' => Tenant::query()->findOrFail($existing->resource_id),
                        'replayed' => true,
                    ];
                }

                $plan = Plan::query()
                    ->where('code', $input['plan_code'])
                    ->where('is_active', true)
                    ->firstOrFail();

                if (Tenant::query()->where('slug', $input['slug'])->exists()) {
                    throw ValidationException::withMessages([
                        'slug' => 'This tenant slug is already in use.',
                    ]);
                }

                $tenant = Tenant::query()->create([
                    'id' => (string) Str::uuid7(),
                    'plan_id' => $plan->getKey(),
                    'slug' => $input['slug'],
                    'legal_name' => $input['legal_name'],
                    'status' => 'onboarding',
                    'data_region' => $input['data_region'],
                    'currency' => $input['currency'],
                    'locale' => $input['locale'],
                    'timezone' => $input['timezone'],
                    'trial_ends_at' => now()->addDays(14),
                ]);

                $this->databaseScope->activate($tenant->getKey());

                $institution = Institution::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'name' => $input['institution_name'],
                    'status' => 'onboarding',
                    'timezone' => $input['timezone'],
                    'locale' => $input['locale'],
                ]);

                Campus::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'institution_id' => $institution->getKey(),
                    'name' => $input['campus_name'],
                    'code' => $input['campus_code'],
                    'status' => 'onboarding',
                    'timezone' => $input['timezone'],
                ]);

                Subscription::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'plan_id' => $plan->getKey(),
                    'status' => 'trialing',
                    'cycle' => 'month',
                    'seats' => 1,
                    'trial_ends_at' => $tenant->trial_ends_at,
                    'version' => 1,
                ]);

                foreach ($plan->features ?? [] as $feature) {
                    FeatureEntitlement::query()->create([
                        'tenant_id' => $tenant->getKey(),
                        'feature_key' => $feature,
                        'enabled' => true,
                        'source' => 'plan',
                        'limits' => $plan->limits[$feature] ?? null,
                    ]);
                }

                // A new school must be able to enroll its first learner without
                // manually creating opaque number-sequence IDs in PostgreSQL.
                // These are configuration rows only: no family/student data.
                foreach (['STUDENT' => 'STU', 'HOUSEHOLD' => 'HH'] as $code => $prefix) {
                    DB::table('tenant_number_sequences')->insert([
                        'id' => (string) Str::uuid7(),
                        'tenant_id' => $tenant->getKey(),
                        'sequence_key_hash' => hash('sha256', $tenant->getKey().'|fresh-start|'.$code),
                        'sequence_code' => $code,
                        'scope_type' => 'tenant',
                        'scope_id' => $tenant->getKey(),
                        'reset_policy' => 'never',
                        'format_pattern' => $prefix.'-{period}-{number}',
                        'next_value' => 1,
                        'padding_width' => 5,
                        'version' => 1,
                        'status' => 'active',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $actorHash = hash('sha256', $tenant->getKey().':'.$actor->getKey());
                $configurationChecksum = hash('sha256', json_encode([
                    'tenant_id' => $tenant->getKey(),
                    'plan_id' => $plan->getKey(),
                    'data_region' => $input['data_region'],
                    'currency' => $input['currency'],
                    'locale' => $input['locale'],
                    'timezone' => $input['timezone'],
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
                $onboardingRunId = (string) Str::uuid7();
                $freshEvidence = FreshSchoolDatabase::evidence($tenant->getKey());

                DB::table('tenant_onboarding_runs')->insert([
                    'id' => $onboardingRunId,
                    'tenant_id' => $tenant->getKey(),
                    'onboarding_key' => 'tenant-'.$tenant->getKey(),
                    'status' => 'in_progress',
                    'data_setup_mode' => 'fresh_start',
                    'required_steps' => json_encode(OnboardingSteps::FRESH_START, JSON_THROW_ON_ERROR),
                    'completed_step_count' => 4,
                    'blocking_item_count' => 0,
                    'configuration_checksum' => $configurationChecksum,
                    'requested_by_hash' => $actorHash,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                foreach ([
                    'organization' => ['legal_name' => $input['legal_name'], 'institution_name' => $input['institution_name']],
                    'region_locale' => ['data_region' => $input['data_region'], 'locale' => $input['locale'], 'timezone' => $input['timezone']],
                    'commercial_contract' => ['plan_code' => $plan->code, 'currency' => $input['currency']],
                    'fresh_database' => $freshEvidence,
                ] as $stepKey => $evidence) {
                    DB::table('tenant_onboarding_steps')->insert([
                        'id' => (string) Str::uuid7(),
                        'tenant_id' => $tenant->getKey(),
                        'tenant_onboarding_run_id' => $onboardingRunId,
                        'step_key' => $stepKey,
                        'status' => 'completed',
                        'evidence_checksum' => $stepKey === 'fresh_database'
                            ? OnboardingEvidence::checksum($evidence)
                            : hash('sha256', json_encode($evidence, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)),
                        'evidence_summary' => json_encode(['source' => 'provisioning_contract', 'data_setup_mode' => 'fresh_start'], JSON_THROW_ON_ERROR),
                        'completed_by_hash' => $actorHash,
                        'completed_at' => now(),
                        'created_at' => now(),
                    ]);
                }

                AuditEvent::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'actor_id' => $actor->getKey(),
                    'action' => 'platform.tenant.provisioned',
                    'aggregate_type' => 'tenant',
                    'aggregate_id' => $tenant->getKey(),
                    'after' => [
                        'status' => 'onboarding',
                        'plan_code' => $plan->code,
                        'institution_id' => $institution->getKey(),
                        'onboarding_run_id' => $onboardingRunId,
                        'completed_step_count' => 4,
                        'data_setup_mode' => 'fresh_start',
                    ],
                    'metadata' => [
                        'owner_invitation_email_hash' => hash('sha256', Str::lower($input['owner_email'])),
                        'idempotency_key_hash' => hash('sha256', $idempotencyKey),
                    ],
                    'occurred_at' => now(),
                ]);

                DB::table('idempotency_keys')->insert([
                    'id' => (string) Str::uuid7(),
                    'scope' => 'platform.tenant.provision',
                    'key_hash' => hash('sha256', $idempotencyKey),
                    'resource_type' => 'tenant',
                    'resource_id' => $tenant->getKey(),
                    'created_at' => now(),
                    'expires_at' => now()->addDay(),
                ]);

                return ['tenant' => $tenant, 'replayed' => false];
            }, attempts: 3);
        } finally {
            $this->databaseScope->clear();
        }
    }
}
