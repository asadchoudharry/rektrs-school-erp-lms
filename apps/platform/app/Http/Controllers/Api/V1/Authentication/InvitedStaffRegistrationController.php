<?php

namespace App\Http\Controllers\Api\V1\Authentication;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\Tenant;
use App\Domain\Identity\Actions\RegisterInvitedStaffAccount;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class InvitedStaffRegistrationController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly PostgresTenantScope $scope,
    ) {}

    public function proof(Request $request, RegisterInvitedStaffAccount $register): JsonResponse
    {
        $input = $request->validate($this->rules());

        return $this->withinTenant($input['tenant_id'], function () use ($register, $input): JsonResponse {
            $register->sendProof($input);

            return response()->json(['data' => ['status' => 'verification_sent']], 202);
        });
    }

    public function register(Request $request, RegisterInvitedStaffAccount $register): JsonResponse
    {
        $input = $request->validate($this->rules() + [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'password' => ['required', 'string', 'min:14', 'max:255'],
            'email_proof' => ['required', 'string', 'max:4096'],
        ]);

        return $this->withinTenant($input['tenant_id'], function () use ($register, $input): JsonResponse {
            $result = $register->handle($input);

            return response()->json(['data' => [
                'id' => $result['membership']->getKey(),
                'status' => $result['membership']->status,
                'next_action' => $result['membership']->status === 'pending_mfa' ? 'Configure your authenticator before signing in.' : 'Sign in using your school account.',
                'next_step_url' => $result['membership']->status === 'pending_mfa' ? '/school-staff/mfa' : '/dashboard',
            ]], 201);
        });
    }

    public function acceptExisting(Request $request, RegisterInvitedStaffAccount $register): JsonResponse
    {
        $input = $request->validate($this->rules() + [
            'password' => ['required', 'string', 'max:255'],
            'email_proof' => ['required', 'string', 'max:4096'],
            'name' => ['prohibited'],
        ]);

        return $this->withinTenant($input['tenant_id'], function () use ($register, $input): JsonResponse {
            $result = $register->acceptExisting($input);

            return response()->json(['data' => [
                'id' => $result['membership']->getKey(),
                'status' => $result['membership']->status,
                'next_action' => $result['membership']->status === 'pending_mfa' ? 'Configure your authenticator before signing in.' : 'Sign in using your school account.',
                'next_step_url' => $result['membership']->status === 'pending_mfa' ? '/school-staff/mfa' : '/dashboard',
            ]], 201);
        });
    }

    /** @return array<string, list<string>> */
    private function rules(): array
    {
        return [
            'tenant_id' => ['required', 'uuid'],
            'invitation_id' => ['required', 'uuid'],
            'invitation_token' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'role_key' => ['prohibited'],
            'permissions' => ['prohibited'],
            'mfa_required' => ['prohibited'],
        ];
    }

    /** @param callable(): JsonResponse $callback */
    private function withinTenant(string $tenantId, callable $callback): JsonResponse
    {
        Tenant::query()->whereKey($tenantId)->where('status', 'active')->firstOrFail();
        $this->context->initialize(tenantId: $tenantId);

        try {
            $this->scope->activate($tenantId);

            return $callback();
        } finally {
            $this->scope->clear();
            $this->context->clear();
        }
    }
}
