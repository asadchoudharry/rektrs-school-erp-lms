<?php

namespace App\Http\Controllers\Api\V1\Intelligence;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Intelligence\Actions\StoreTenantAiProviderCredential;
use App\Domain\Intelligence\Models\AiProviderCredential;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class AiProviderCredentialController extends Controller
{
    public function show(): JsonResponse
    {
        Gate::authorize('intelligence.runtime_policies.manage');
        $institution = app(TenantContext::class)->institutionId();
        abort_unless($institution !== null, 422);
        $credential = AiProviderCredential::query()
            ->where('institution_id', $institution)
            ->where('provider_key', StoreTenantAiProviderCredential::PROVIDER)
            ->first();

        return response()->json(['data' => [
            'provider_catalog' => [[
                'provider_key' => 'google_gemini',
                'label' => 'Google Gemini API',
                'free_tier_models' => ['gemini-3.1-flash-lite', 'gemini-3.8-flash'],
                'free_tier_note' => 'Free-tier pricing is published for these models; each tenant account still requires independent free-tier verification.',
            ]],
            'configuration' => $credential === null ? null : [
                'id' => $credential->getKey(),
                'provider_key' => $credential->provider_key,
                'model_key' => $credential->model_key,
                'credential_configured' => true,
                'credential_mask' => '••••'.substr($credential->credential_fingerprint, -4),
                'configuration_version' => $credential->configuration_version,
                'status' => $credential->status,
                'execution_enabled' => false,
            ],
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, StoreTenantAiProviderCredential $store): JsonResponse
    {
        Gate::authorize('intelligence.runtime_policies.manage');
        $input = $request->validate([
            'model_key' => ['required', 'string', 'in:gemini-3.1-flash-lite,gemini-3.8-flash'],
            'api_key' => ['required', 'string', 'min:20', 'max:4096'],
            'configuration_version' => ['required', 'integer', 'min:0'],
        ]);
        $credential = $store->handle($request->user(), $input);

        return response()->json(['data' => [
            'provider_key' => $credential->provider_key,
            'model_key' => $credential->model_key,
            'credential_configured' => true,
            'credential_mask' => '••••'.substr($credential->credential_fingerprint, -4),
            'configuration_version' => $credential->configuration_version,
            'status' => $credential->status,
            'execution_enabled' => false,
        ]], 201)->header('Cache-Control', 'private, no-store');
    }
}
