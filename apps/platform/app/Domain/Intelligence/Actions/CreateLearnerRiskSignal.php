<?php

namespace App\Domain\Intelligence\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Intelligence\Models\LearnerRiskSignal;
use App\Domain\Sis\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CreateLearnerRiskSignal
{
    private const ALLOWED_FACTORS = ['attendance', 'assessment', 'engagement', 'fee_contact'];

    /** @param array<string, mixed> $input
     * @return array{signal:LearnerRiskSignal,replayed:bool}
     */
    public function handle(User $actor, Student $student, array $input): array
    {
        Gate::forUser($actor)->authorize('intelligence.risk_signals.create');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);

        return DB::transaction(function () use ($actor, $student, $input, $context, $institutionId): array {
            $factors = $input['factor_evidence'];
            $factorNames = array_keys($factors);
            if (array_diff($factorNames, self::ALLOWED_FACTORS) !== []) {
                throw ValidationException::withMessages([
                    'factor_evidence' => 'Protected attributes, health notes and free-text comments are forbidden risk factors.',
                ]);
            }
            if ((int) $input['score_basis_points'] < 0 || (int) $input['score_basis_points'] > 10000) {
                throw ValidationException::withMessages(['score_basis_points' => 'Risk score must use 0–10000 basis points.']);
            }

            $existing = LearnerRiskSignal::query()->where('signal_key', $input['signal_key'])->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->evidence_checksum, $input['evidence_checksum'])) {
                    throw ValidationException::withMessages(['signal_key' => 'Signal identity was replayed with different evidence.']);
                }

                return ['signal' => $existing, 'replayed' => true];
            }

            $signal = LearnerRiskSignal::query()->create([
                'institution_id' => $institutionId,
                'campus_id' => $context->campusId(),
                'student_id' => $student->getKey(),
                'signal_key' => $input['signal_key'],
                'signal_type' => $input['signal_type'],
                'score_basis_points' => $input['score_basis_points'],
                'factor_evidence' => $factors,
                'explanation_version' => $input['explanation_version'],
                'evidence_checksum' => $input['evidence_checksum'],
                'status' => 'pending_review',
                'generated_by' => $actor->getKey(),
                'expires_at' => $input['expires_at'],
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'intelligence.risk_signal.created',
                'aggregate_type' => 'learner_risk_signal',
                'aggregate_id' => $signal->getKey(),
                'after' => [
                    'signal_type' => $signal->signal_type,
                    'score_basis_points' => $signal->score_basis_points,
                    'status' => 'pending_review',
                    'automatic_consequence' => 'none',
                ],
                'metadata' => ['evidence_checksum' => $signal->evidence_checksum, 'factor_names' => $factorNames],
                'occurred_at' => now(),
            ]);

            return ['signal' => $signal, 'replayed' => false];
        }, attempts: 3);
    }
}
