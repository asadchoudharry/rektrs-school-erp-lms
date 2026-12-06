<?php

namespace App\Domain\Intelligence\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Intelligence\Contracts\EducationalAiProvider;
use App\Domain\Intelligence\Models\AiAssistantProfile;
use App\Domain\Intelligence\Models\AiGuardianConsent;
use App\Domain\Intelligence\Models\AiInteractionRun;
use App\Domain\Intelligence\Models\AiRetrievalReceipt;
use App\Domain\Intelligence\Models\AiRuntimePolicy;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

final class RunRoleAssistant
{
    public function __construct(private readonly EducationalAiProvider $provider) {}

    /** @param array<string, mixed> $input
     * @return array{run:AiInteractionRun,response:array<string,mixed>|null,replayed:bool}
     */
    public function handle(User $actor, AiAssistantProfile $profile, array $input): array
    {
        Gate::forUser($actor)->authorize('intelligence.assistants.run');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);

        return DB::transaction(function () use ($actor, $profile, $input, $context, $institutionId): array {
            if ($profile->status !== 'approved' || ! $profile->human_review_required || $profile->provider_storage_enabled) {
                throw ValidationException::withMessages(['profile' => 'Assistant profile has not passed the human-review and provider-storage gate.']);
            }

            $existing = AiInteractionRun::query()->where('run_key', $input['run_key'])->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->input_checksum, $input['input_checksum'])) {
                    throw ValidationException::withMessages(['run_key' => 'Assistant run identity was replayed with different evidence.']);
                }

                return ['run' => $existing, 'response' => null, 'replayed' => true];
            }

            $consent = null;
            if ($input['age_mode'] === 'minor') {
                $consent = AiGuardianConsent::query()
                    ->whereKey($input['consent_receipt_id'])
                    ->where('purpose_code', $input['purpose_code'])
                    ->where('status', 'active')
                    ->where('expires_at', '>', now())
                    ->first();
                if (! $consent) {
                    throw ValidationException::withMessages(['consent_receipt_id' => 'Active guardian consent evidence is required for a minor.']);
                }
            }

            $retrievalReceipt = AiRetrievalReceipt::query()
                ->whereKey($input['retrieval_receipt_id'])
                ->where('purpose_code', $input['purpose_code'])
                ->where('status', 'approved')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();
            if (! $retrievalReceipt) {
                throw ValidationException::withMessages(['retrieval_receipt_id' => 'An active tenant-scoped retrieval approval receipt is required.']);
            }
            if (
                (int) $retrievalReceipt->direct_identifier_count !== 0
                || (int) $retrievalReceipt->foreign_tenant_record_count !== 0
                || (int) $retrievalReceipt->cohort_size < 20
            ) {
                throw ValidationException::withMessages(['retrieval_receipt_id' => 'Retrieval evidence failed identifier, tenant-isolation or minimum-cohort controls.']);
            }
            $aggregateContextChecksum = hash(
                'sha256',
                json_encode($input['aggregate_context'], JSON_THROW_ON_ERROR),
            );
            if (! hash_equals($retrievalReceipt->aggregate_context_checksum, $aggregateContextChecksum)) {
                throw ValidationException::withMessages(['aggregate_context' => 'Aggregate context does not match the approved retrieval receipt.']);
            }
            $approvedReferences = $retrievalReceipt->evidence_references;
            $requestedReferences = $input['evidence_references'];
            sort($approvedReferences);
            sort($requestedReferences);
            if ($approvedReferences !== $requestedReferences) {
                throw ValidationException::withMessages(['evidence_references' => 'Evidence references exceed the approved retrieval receipt.']);
            }

            $runtimePolicy = AiRuntimePolicy::query()
                ->where('ai_assistant_profile_id', $profile->getKey())
                ->where('status', 'active')
                ->where('window_starts_at', '<=', now())
                ->where('window_ends_at', '>', now())
                ->lockForUpdate()
                ->first();
            if (! $runtimePolicy) {
                throw ValidationException::withMessages(['profile' => 'No active request, token and cost policy covers this assistant run.']);
            }
            if ((int) $runtimePolicy->cost_limit_microunits !== 0
                || (int) $runtimePolicy->cost_consumed_microunits !== 0
                || (int) $input['reserved_cost_microunits'] !== 0) {
                throw ValidationException::withMessages(['profile' => 'Only zero-cost assistant execution is permitted.']);
            }
            if ($runtimePolicy->circuit_state === 'open' && $runtimePolicy->circuit_open_until?->isFuture()) {
                throw ValidationException::withMessages(['profile' => 'The assistant circuit is open pending supervised recovery.']);
            }
            if (count($input['aggregate_context']) > (int) $runtimePolicy->max_context_records) {
                throw ValidationException::withMessages(['aggregate_context' => 'Aggregate context exceeds the approved runtime-policy limit.']);
            }
            if (
                (int) $runtimePolicy->request_count + 1 > (int) $runtimePolicy->request_limit
                || (int) $runtimePolicy->token_count + (int) $input['estimated_input_tokens'] > (int) $runtimePolicy->token_limit
                || (int) $runtimePolicy->cost_consumed_microunits + (int) $input['reserved_cost_microunits'] > (int) $runtimePolicy->cost_limit_microunits
            ) {
                throw ValidationException::withMessages(['profile' => 'The approved request, token or cost budget would be exceeded.']);
            }

            $expectedChecksum = hash('sha256', json_encode([
                'question' => $input['question'],
                'aggregate_context' => $input['aggregate_context'],
                'evidence_references' => $input['evidence_references'],
            ], JSON_THROW_ON_ERROR));
            if (! hash_equals($expectedChecksum, $input['input_checksum'])) {
                throw ValidationException::withMessages(['input_checksum' => 'Assistant input checksum does not match the approved aggregate payload.']);
            }

            $runtimePolicy->forceFill([
                'request_count' => (int) $runtimePolicy->request_count + 1,
                'token_count' => (int) $runtimePolicy->token_count + (int) $input['estimated_input_tokens'],
                'cost_consumed_microunits' => (int) $runtimePolicy->cost_consumed_microunits + (int) $input['reserved_cost_microunits'],
            ])->save();

            try {
                $providerResult = $this->provider->generateSupportInsight([
                    'role' => $profile->role_code,
                    'locale' => $profile->locale,
                    'question' => $input['question'],
                    'aggregate_context' => $input['aggregate_context'],
                    'evidence_references' => $input['evidence_references'],
                ]);
                $runtimePolicy->forceFill([
                    'consecutive_failures' => 0,
                    'circuit_state' => 'closed',
                    'circuit_open_until' => null,
                ])->save();
            } catch (Throwable) {
                $failures = (int) $runtimePolicy->consecutive_failures + 1;
                $circuitOpen = $failures >= (int) $runtimePolicy->failure_threshold;
                $runtimePolicy->forceFill([
                    'consecutive_failures' => $failures,
                    'circuit_state' => $circuitOpen ? 'open' : 'closed',
                    'circuit_open_until' => $circuitOpen
                        ? now()->addSeconds((int) $runtimePolicy->cooldown_seconds)
                        : null,
                ])->save();
                $providerResult = [
                    'status' => 'failed',
                    'model' => (string) $profile->model,
                    'moderation_outcome' => 'unavailable',
                    'provider_request_id_hash' => null,
                    'response' => null,
                    'refusal_reason_code' => 'provider_unavailable',
                ];
            }
            $responseChecksum = $providerResult['response'] === null
                ? null
                : hash('sha256', json_encode($providerResult['response'], JSON_THROW_ON_ERROR));

            $run = AiInteractionRun::query()->create([
                'institution_id' => $institutionId,
                'campus_id' => $context->campusId(),
                'ai_assistant_profile_id' => $profile->getKey(),
                'ai_guardian_consent_id' => $consent?->getKey(),
                'ai_retrieval_receipt_id' => $retrievalReceipt->getKey(),
                'ai_runtime_policy_id' => $runtimePolicy->getKey(),
                'run_key' => $input['run_key'],
                'purpose_code' => $input['purpose_code'],
                'requested_by' => $actor->getKey(),
                'input_checksum' => $input['input_checksum'],
                'evidence_references' => $input['evidence_references'],
                'model' => $providerResult['model'],
                'moderation_outcome' => $providerResult['moderation_outcome'],
                'provider_request_id_hash' => $providerResult['provider_request_id_hash'],
                'response_checksum' => $responseChecksum,
                'status' => $providerResult['status'],
                'refusal_reason_code' => $providerResult['refusal_reason_code'],
                'human_review_required' => true,
                'reserved_input_tokens' => $input['estimated_input_tokens'],
                'reserved_cost_microunits' => $input['reserved_cost_microunits'],
                'expires_at' => $input['expires_at'],
                'completed_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'intelligence.assistant.run_completed',
                'aggregate_type' => 'ai_interaction_run',
                'aggregate_id' => $run->getKey(),
                'after' => [
                    'status' => $run->status,
                    'model' => $run->model,
                    'moderation_outcome' => $run->moderation_outcome,
                    'human_review_required' => true,
                ],
                'metadata' => [
                    'input_checksum' => $run->input_checksum,
                    'response_checksum' => $run->response_checksum,
                    'evidence_references' => $run->evidence_references,
                    'retrieval_receipt_id' => $run->ai_retrieval_receipt_id,
                    'runtime_policy_id' => $run->ai_runtime_policy_id,
                    'circuit_state' => $runtimePolicy->circuit_state,
                ],
                'occurred_at' => now(),
            ]);

            return ['run' => $run, 'response' => $providerResult['response'], 'replayed' => false];
        }, attempts: 3);
    }
}
