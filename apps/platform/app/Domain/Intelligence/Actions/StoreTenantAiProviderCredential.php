<?php

namespace App\Domain\Intelligence\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Intelligence\Models\AiProviderCredential;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class StoreTenantAiProviderCredential
{
    public const PROVIDER = 'google_gemini';

    /** @param array{model_key:string,api_key:string,configuration_version:int} $input */
    public function handle(User $actor, array $input): AiProviderCredential
    {
        Gate::forUser($actor)->authorize('intelligence.runtime_policies.manage');
        if (! in_array($input['model_key'], ['gemini-3.1-flash-lite', 'gemini-3.8-flash'], true)) {
            throw ValidationException::withMessages(['model_key' => 'Choose a model from the approved free-tier catalogue.']);
        }

        $context = app(TenantContext::class);
        $institution = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);
        $version = (int) $input['configuration_version'];

        return DB::transaction(function () use ($actor, $input, $context, $institution, $version): AiProviderCredential {
            $credential = AiProviderCredential::query()
                ->where('institution_id', $institution)
                ->where('provider_key', self::PROVIDER)
                ->lockForUpdate()
                ->first();

            if ($credential !== null && (int) $credential->configuration_version !== $version) {
                abort(409, 'AI provider configuration changed. Refresh before replacing credentials.');
            }
            if ($credential === null && $version !== 0) {
                abort(409, 'AI provider configuration does not exist. Refresh before saving.');
            }

            $credential ??= new AiProviderCredential([
                'institution_id' => $institution,
                'provider_key' => self::PROVIDER,
            ]);
            $fingerprint = substr(hash('sha256', $input['api_key']), 0, 16);
            $credential->forceFill([
                'model_key' => $input['model_key'],
                'encrypted_credentials' => ['api_key' => $input['api_key']],
                'credential_fingerprint' => $fingerprint,
                'configuration_version' => $version + 1,
                'status' => 'pending_free_tier_verification',
                'configured_by' => $actor->getKey(),
            ])->save();

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'intelligence.provider_credentials.saved',
                'aggregate_type' => 'ai_provider_credential',
                'aggregate_id' => $credential->getKey(),
                'after' => [
                    'provider_key' => self::PROVIDER,
                    'model_key' => $credential->model_key,
                    'configuration_version' => $credential->configuration_version,
                    'status' => $credential->status,
                    'credential_fingerprint' => $fingerprint,
                ],
                'occurred_at' => now(),
            ]);

            return $credential;
        }, attempts: 3);
    }
}
