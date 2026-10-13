<?php

namespace App\Domain\Onboarding\Actions;

use App\Domain\ControlPlane\Actions\ProvisionTenant;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ProvisionReviewedSchoolApplication
{
    public function __construct(private readonly ProvisionTenant $provisionTenant) {}

    /**
     * @param  array{plan_code:string,slug:string,data_region:string,currency:string,locale:string,timezone:string,campus_code:string,review_acknowledged:bool}  $input
     * @return array{application_id:string,tenant_id:string,replayed:bool}
     */
    public function handle(User $actor, string $applicationId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.onboarding.manage');
        Gate::forUser($actor)->authorize('platform.tenants.create');

        if (! $input['review_acknowledged']) {
            throw ValidationException::withMessages([
                'review_acknowledged' => 'A platform operator must explicitly acknowledge reviewing the application.',
            ]);
        }

        return DB::transaction(function () use ($actor, $applicationId, $input): array {
            $application = DB::table('school_signup_requests')
                ->where('id', $applicationId)->lockForUpdate()->firstOrFail();

            // Actor and every mutable provisioning choice form one immutable
            // conversion intent. Another operator cannot reuse the receipt.
            $canonical = [
                'version' => 1,
                'application_id' => $applicationId,
                'actor_id' => (string) $actor->getKey(),
                'plan_code' => $input['plan_code'],
                'slug' => $input['slug'],
                'data_region' => $input['data_region'],
                'currency' => $input['currency'],
                'locale' => $input['locale'],
                'timezone' => $input['timezone'],
                'campus_code' => $input['campus_code'],
            ];
            $fingerprint = hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            $actorHash = hash('sha256', $applicationId.'|'.$actor->getKey());

            if ($application->status === 'provisioned') {
                if ($application->provisioned_tenant_id === null
                    || ! is_string($application->conversion_fingerprint)
                    || ! hash_equals($application->conversion_fingerprint, $fingerprint)
                    || ! is_string($application->conversion_actor_hash)
                    || ! hash_equals($application->conversion_actor_hash, $actorHash)) {
                    throw ValidationException::withMessages([
                        'application' => 'Application was already converted with different or unverifiable details.',
                    ]);
                }

                return [
                    'application_id' => $applicationId,
                    'tenant_id' => (string) $application->provisioned_tenant_id,
                    'replayed' => true,
                ];
            }

            if ($application->status !== 'under_review' || $application->provisioned_tenant_id !== null) {
                throw ValidationException::withMessages([
                    'application' => 'Only a reviewed, unprovisioned school application can be converted.',
                ]);
            }

            $created = $this->provisionTenant->handle($actor, [
                'legal_name' => (string) $application->school_name,
                'slug' => $input['slug'],
                'plan_code' => $input['plan_code'],
                'data_region' => $input['data_region'],
                'currency' => $input['currency'],
                'locale' => $input['locale'],
                'timezone' => $input['timezone'],
                'institution_name' => (string) $application->school_name,
                'campus_name' => (string) $application->campus_name,
                'campus_code' => $input['campus_code'],
                'owner_email' => Str::lower(Crypt::decryptString((string) $application->owner_email_ciphertext)),
            ], 'reviewed-school-application-'.$applicationId);

            if ($created['replayed']) {
                // Conversion must be atomic; an unexpected ProvisionTenant
                // receipt with no linked application is never adopted.
                throw ValidationException::withMessages([
                    'application' => 'An unlinked provisioning receipt requires platform reconciliation.',
                ]);
            }

            DB::table('school_signup_requests')
                ->where('id', $applicationId)
                ->where('status', 'under_review')
                ->whereNull('provisioned_tenant_id')
                ->update([
                    'status' => 'provisioned',
                    'provisioned_tenant_id' => $created['tenant']->getKey(),
                    'conversion_fingerprint' => $fingerprint,
                    'conversion_actor_hash' => $actorHash,
                    'updated_at' => now(),
                ]);

            return [
                'application_id' => $applicationId,
                'tenant_id' => (string) $created['tenant']->getKey(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
