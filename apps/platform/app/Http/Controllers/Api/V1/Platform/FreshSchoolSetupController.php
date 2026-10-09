<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\Tenant;
use App\Domain\Onboarding\Actions\ApproveTenantActivation;
use App\Domain\Onboarding\Actions\InviteFreshSchoolOwner;
use App\Domain\Onboarding\Actions\RecordTenantOnboardingStep;
use App\Domain\Onboarding\Actions\RequestTenantActivation;
use App\Http\Controllers\Controller;
use App\Support\Tenancy\PostgresTenantScope;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class FreshSchoolSetupController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly PostgresTenantScope $scope,
    ) {}

    public function inviteOwner(Request $request, Tenant $tenant, InviteFreshSchoolOwner $action): JsonResponse
    {
        $input = $request->validate([
            'invitation_key' => ['required', 'string', 'min:16', 'max:180'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'expires_at' => ['required', 'date', 'after:now', 'before_or_equal:'.now()->addHours(72)->toIso8601String()],
        ]);

        return $this->withinSchool($tenant, function () use ($request, $tenant, $action, $input): JsonResponse {
            $result = $action->handle($request->user(), (string) $tenant->getKey(), $input);

            return response()->json([
                'data' => [
                    'id' => $result['invitation']->getKey(),
                    'status' => $result['invitation']->status,
                    'expires_at' => CarbonImmutable::parse($result['invitation']->getRawOriginal('expires_at'))->toIso8601String(),
                ],
                'meta' => [
                    'replayed' => $result['replayed'],
                    'invitation_token' => $result['invitation_token'],
                    'token_disclosure' => $result['replayed'] ? 'not_reissued' : 'one_time',
                ],
            ], $result['replayed'] ? 200 : 201);
        });
    }

    public function step(Request $request, Tenant $tenant, RecordTenantOnboardingStep $action): JsonResponse
    {
        $input = $request->validate([
            'step_key' => ['required', Rule::in(['owner_identity', 'academic_setup', 'launch_readiness'])],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'evidence_summary' => ['nullable', 'array', 'max:12'],
            'completed_at' => ['required', 'date'],
        ]);

        return $this->withinSchool($tenant, function () use ($request, $tenant, $action, $input): JsonResponse {
            $result = $action->handle($request->user(), (string) $tenant->getKey(), $input);
            $step = $result['step'];

            return response()->json(['data' => [
                'id' => $step->id, 'step_key' => $step->step_key, 'status' => $step->status,
                'completed_at' => $step->completed_at,
            ], 'meta' => ['replayed' => $result['replayed']]], $result['replayed'] ? 200 : 201);
        });
    }

    public function requestActivation(Request $request, Tenant $tenant, RequestTenantActivation $action): JsonResponse
    {
        $input = $request->validate([
            'request_key' => ['required', 'string', 'min:16', 'max:180'],
            'readiness_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        return $this->withinSchool($tenant, function () use ($request, $tenant, $action, $input): JsonResponse {
            $result = $action->handle($request->user(), (string) $tenant->getKey(), $input);

            return response()->json(['data' => $this->activationReceipt($result['request']),
                'meta' => ['replayed' => $result['replayed']]], $result['replayed'] ? 200 : 201);
        });
    }

    public function approveActivation(Request $request, Tenant $tenant, string $activationRequest, ApproveTenantActivation $action): JsonResponse
    {
        $input = $request->validate(['approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/']]);

        return $this->withinSchool($tenant, function () use ($request, $activationRequest, $action, $input): JsonResponse {
            return response()->json(['data' => $this->activationReceipt(
                $action->handle($request->user(), $activationRequest, $input['approval_evidence_checksum']),
            )]);
        });
    }

    /** @return array<string,mixed> */
    private function activationReceipt(object $row): array
    {
        return ['id' => $row->id, 'status' => $row->status,
            'requested_at' => $row->requested_at, 'approved_at' => $row->approved_at];
    }

    /** Global platform setup authority is confined to fresh onboarding actions. */
    private function withinSchool(Tenant $tenant, Closure $operation): JsonResponse
    {
        abort_unless(in_array($tenant->status, ['onboarding', 'active'], true), 404);
        $tenantId = (string) $tenant->getKey();
        $this->context->initialize(tenantId: $tenantId);
        try {
            $this->scope->activate($tenantId);
            abort_unless(DB::table('tenant_onboarding_runs')->where('tenant_id', $tenantId)
                ->where('data_setup_mode', 'fresh_start')->exists(), 404);

            return $operation();
        } finally {
            $this->scope->clear();
            $this->context->clear();
        }
    }
}
