<?php

namespace App\Domain\Onboarding\Actions;

use App\Domain\Onboarding\Support\SystemActor;
use Illuminate\Support\Facades\DB;

final class AutoActivateSelfServiceSchool
{
    public function handle(string $tenantId): void
    {
        if (! config('onboarding.self_service') || ! DB::table('self_service_onboarding_requests')->where('provisioned_tenant_id', $tenantId)->exists()) {
            return;
        }
        SystemActor::run(function ($actor) use ($tenantId): void {
            DB::transaction(function () use ($actor, $tenantId): void {
                app(VerifyFreshSchoolLaunchReadiness::class)->handle($actor, $tenantId);
                $request = app(RequestTenantActivation::class)->handle($actor, $tenantId, [
                    'request_key' => 'self-service-'.$tenantId,
                ]);
                app(ApproveTenantActivation::class)->handle($actor, $request['request']->id);
            });
        });
    }
}
