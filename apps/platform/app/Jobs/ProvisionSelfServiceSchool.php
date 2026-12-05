<?php

namespace App\Jobs;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Actions\ProvisionTenant;
use App\Domain\Onboarding\Actions\InviteFreshSchoolOwner;
use App\Domain\Onboarding\Support\SelfServiceIntakeScope;
use App\Domain\Onboarding\Support\SelfServiceMailTransport;
use App\Domain\Onboarding\Support\SystemActor;
use App\Mail\SchoolOwnerClaimMail;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

final class ProvisionSelfServiceSchool implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public readonly string $requestId) {}

    public function handle(ProvisionTenant $provision, InviteFreshSchoolOwner $invite, TenantContext $context, PostgresTenantScope $scope): void
    {
        if (! config('onboarding.self_service')) {
            return;
        }
        if (! SelfServiceMailTransport::available() && ! app()->environment('testing')) {
            throw new \RuntimeException('Self-service requires a private mail transport.');
        }
        SystemActor::run(function ($actor) use ($provision, $invite, $context, $scope): void {
            SelfServiceIntakeScope::run('request_id', $this->requestId, function () use ($actor, $provision, $invite, $context, $scope): void {
                $row = DB::table('self_service_onboarding_requests')->where('id', $this->requestId)->lockForUpdate()->firstOrFail();
                if ($row->emailed_at !== null) {
                    return;
                }
                $input = json_decode(Crypt::decryptString($row->payload), true, flags: JSON_THROW_ON_ERROR);
                if ($row->provisioned_tenant_id === null) {
                    $created = $provision->handle($actor, [
                        'legal_name' => $input['school_name'], 'institution_name' => $input['school_name'],
                        'campus_name' => $input['campus_name'], 'campus_code' => 'MAIN',
                        'slug' => 'school-'.$this->requestId, 'plan_code' => $input['plan_code'],
                        'owner_email' => $input['owner_email'], 'data_region' => config('onboarding.region'),
                        'currency' => config('onboarding.currency'), 'locale' => config('onboarding.locale'),
                        'timezone' => config('onboarding.timezone'),
                    ], 'self-service-'.$this->requestId);
                    $tenant = (string) $created['tenant']->getKey();
                    $context->initialize(tenantId: $tenant);
                    try {
                        $scope->activate($tenant);
                        $result = $invite->handle($actor, $tenant, [
                            'invitation_key' => 'self-service-'.$this->requestId,
                            'email' => $input['owner_email'], 'expires_at' => now()->addDay()->toIso8601String(),
                        ]);
                        $claim = [
                            'tenant_id' => $tenant, 'invitation_id' => (string) $result['invitation']->getKey(),
                            'invitation_token' => $result['invitation_token'],
                        ];
                        if (! is_string($claim['invitation_token'])) {
                            throw new \RuntimeException('Missing new invitation token.');
                        }
                        DB::table('self_service_onboarding_requests')->where('id', $this->requestId)->update([
                            'provisioned_tenant_id' => $tenant, 'claim_ciphertext' => Crypt::encryptString(json_encode($claim, JSON_THROW_ON_ERROR)),
                            'updated_at' => now(),
                        ]);
                    } finally {
                        $scope->clear();
                        $context->clear();
                    }
                }
            });
            // Persist encrypted delivery evidence before the external side effect.
            SelfServiceIntakeScope::run('request_id', $this->requestId, function (): void {
                $row = DB::table('self_service_onboarding_requests')->where('id', $this->requestId)->lockForUpdate()->firstOrFail();
                if ($row->emailed_at !== null) {
                    return;
                }
                $input = json_decode(Crypt::decryptString($row->payload), true, flags: JSON_THROW_ON_ERROR);
                $claim = json_decode(Crypt::decryptString($row->claim_ciphertext), true, flags: JSON_THROW_ON_ERROR);
                $origin = rtrim((string) config('onboarding.claim_origin'), '/');
                if (! str_starts_with($origin, 'https://')) {
                    throw new \RuntimeException('HTTPS claim origin required.');
                }
                Mail::to($input['owner_email'])->send(new SchoolOwnerClaimMail($origin.'/school-owner/onboarding#'.http_build_query($claim)));
                DB::table('self_service_onboarding_requests')->where('id', $this->requestId)->update([
                    'emailed_at' => now(), 'claim_ciphertext' => null, 'updated_at' => now(),
                ]);
            });
        });
    }
}
