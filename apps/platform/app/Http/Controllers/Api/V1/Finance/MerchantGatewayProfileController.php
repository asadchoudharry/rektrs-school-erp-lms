<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Finance;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Finance\Actions\CreateGatewayServiceActor;
use App\Domain\Finance\Actions\ManageMerchantGateway;
use App\Domain\Finance\Actions\ProvisionMerchantCredentials;
use App\Domain\Finance\Models\PaymentGatewayProfile;
use App\Domain\Finance\Support\GatewayCredentialVault;
use App\Domain\Finance\Support\PaymentGatewayAdapterCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class MerchantGatewayProfileController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('finance.gateways.manage');
        $context = app(TenantContext::class);
        $institution = $context->institutionId() ?? throw ValidationException::withMessages([
            'context' => 'Institution context is required.',
        ]);

        return response()->json(['data' => PaymentGatewayProfile::query()
            ->where('institution_id', $institution)
            ->where(function ($query) use ($context): void {
                $query->whereNull('campus_id')->orWhere('campus_id', $context->campusId());
            })->orderBy('provider')->orderBy('mode')
            ->get(['id', 'provider', 'mode', 'status', 'allowed_currencies', 'configuration_version', 'verified_at', 'system_actor_id', 'tenant_id', 'institution_id', 'campus_id', 'secret_reference'])->map(static function (PaymentGatewayProfile $profile): array {
                return [...$profile->only(['id', 'provider', 'mode', 'status', 'allowed_currencies', 'configuration_version', 'verified_at', 'system_actor_id']), 'credentials_configured' => app(GatewayCredentialVault::class)->configured($profile)];
            })]);
    }

    public function transition(Request $request, string $profile, ManageMerchantGateway $action): JsonResponse
    {
        Gate::authorize('finance.gateways.manage');
        $input = $request->validate([
            'configuration_version' => ['required', 'integer', 'min:1'],
            'operation' => ['required', Rule::in(['verify', 'enable', 'disable', 'invalidate'])],
        ]);

        return response()->json(['data' => $action->transition(
            $request->user(), $profile, (int) $input['configuration_version'], $input['operation'],
        )]);
    }

    public function serviceActor(Request $request, string $profile, CreateGatewayServiceActor $action): JsonResponse
    {
        Gate::authorize('finance.gateways.manage');
        $input = $request->validate(['configuration_version' => ['required', 'integer', 'min:1']]);
        $issued = $action->handle($request->user(), $profile, (int) $input['configuration_version']);

        return response()->json(['data' => [
            'service_actor_id' => $issued['actor']->getKey(),
            'token' => $issued['token'],
            'token_type' => 'Bearer',
            'expires_at' => $issued['expires_at'],
            'abilities' => $issued['abilities'],
        ], 'meta' => ['token_disclosure' => 'one_time']], 201)->header('Cache-Control', 'no-store');
    }

    public function credentials(Request $request, string $profile, ProvisionMerchantCredentials $action): JsonResponse
    {
        Gate::authorize('finance.gateways.manage');
        $input = $request->validate([
            'configuration_version' => ['required', 'integer', 'min:1'],
            'credential_token' => ['required', 'uuid'],
            'service_actor_id' => ['required', 'uuid'],
        ]);

        return response()->json(['data' => $action->handle(
            $request->user(), $profile, (int) $input['configuration_version'],
            $input['credential_token'], $input['service_actor_id'],
        )]);
    }

    public function store(Request $request, PaymentGatewayAdapterCatalog $catalog): JsonResponse
    {
        Gate::authorize('finance.gateways.manage');
        $context = app(TenantContext::class);
        $institution = $context->institutionId() ?? throw ValidationException::withMessages([
            'context' => 'Institution context is required.',
        ]);
        $input = $request->validate([
            'provider' => ['required', 'string', Rule::in(array_keys($catalog->profiles()))],
            'mode' => ['required', Rule::in(['sandbox'])],
            'allowed_currencies' => ['required', 'array', 'min:1', 'max:20'],
            'allowed_currencies.*' => ['required', 'string', 'regex:/^[A-Z]{3}$/D', 'distinct'],
        ]);
        $currencies = $input['allowed_currencies'];
        sort($currencies);
        $actor = $request->user();

        // Provision a disabled placeholder only. Credential and service-actor
        // binding require a separate governed operation before verification.
        return DB::transaction(function () use ($context, $institution, $input, $currencies, $actor): JsonResponse {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
                'merchant-profile:'.$context->tenantId().':'.$institution.':'.$input['provider'].':sandbox',
            ]);
            $existing = PaymentGatewayProfile::query()
                ->where('institution_id', $institution)
                ->where('provider', $input['provider'])
                ->where('mode', 'sandbox')
                ->lockForUpdate()->first();

            if ($existing) {
                if (! hash_equals((string) $existing->getAttribute('campus_id'), (string) $context->campusId())
                    || json_encode($existing->getAttribute('allowed_currencies'), JSON_THROW_ON_ERROR) !== json_encode($currencies, JSON_THROW_ON_ERROR)) {
                    abort(409, 'A different merchant profile already exists.');
                }

                return response()->json(['data' => [...$existing->toArray(), 'credentials_configured' => app(GatewayCredentialVault::class)->configured($existing)], 'meta' => ['replayed' => true]]);
            }

            $profile = PaymentGatewayProfile::query()->create([
                'institution_id' => $institution,
                'campus_id' => $context->campusId(),
                'provider' => $input['provider'],
                'mode' => 'sandbox',
                'status' => 'disabled',
                'merchant_reference_hash' => hash('sha256', random_bytes(32)),
                'secret_reference' => 'unprovisioned',
                'allowed_currencies' => $currencies,
                'capabilities' => [],
                'configuration_version' => 1,
                'system_actor_id' => $actor->getKey(),
                'verified_at' => null,
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'finance.gateway.created',
                'aggregate_type' => 'payment_gateway_profile',
                'aggregate_id' => $profile->getKey(),
                'after' => ['provider' => $profile->provider, 'status' => 'disabled', 'configuration_version' => 1],
                'occurred_at' => now(),
            ]);

            return response()->json(['data' => [...$profile->toArray(), 'credentials_configured' => false], 'meta' => ['replayed' => false]], 201);
        }, attempts: 3);
    }
}
