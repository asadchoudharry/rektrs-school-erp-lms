<?php

namespace App\Http\Controllers\Api\V1\Authentication;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\Tenant;
use App\Domain\Onboarding\Actions\ClaimFreshSchoolOwner;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class FreshSchoolOwnerClaimController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly PostgresTenantScope $scope,
    ) {}

    /** Owner invitation proof is checked by the domain, not by client-supplied tenant headers. */
    public function __invoke(Request $request, ClaimFreshSchoolOwner $claim): JsonResponse
    {
        $input = $request->validate([
            'tenant_id' => ['required', 'uuid'],
            'invitation_id' => ['required', 'uuid'],
            'invitation_token' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'password' => ['required', 'string', 'min:14', 'max:255'],
        ]);

        $tenant = Tenant::query()->whereKey($input['tenant_id'])->where('status', 'onboarding')->firstOrFail();
        $tenantId = (string) $tenant->getKey();
        $this->context->initialize(tenantId: $tenantId);

        try {
            $this->scope->activate($tenantId);
            $claimed = $claim->handle($tenantId, $input);

            return response()->json(['data' => [
                'id' => $claimed['membership_id'],
                'status' => $claimed['status'],
                'next_action' => 'After school activation, sign in and complete tenant MFA enrollment.',
            ]], 201);
        } finally {
            $this->scope->clear();
            $this->context->clear();
        }
    }
}
