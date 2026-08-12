<?php

namespace App\Domain\Intelligence\Actions;

use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Intelligence\Models\AnalyticsMetricDefinition;
use App\Domain\Intelligence\Models\AnalyticsSnapshot;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RecordAnalyticsSnapshot
{
    /** @param array<string, mixed> $input
     * @return array{snapshot:AnalyticsSnapshot,replayed:bool}
     */
    public function handle(User $actor, AnalyticsMetricDefinition $metric, array $input): array
    {
        Gate::forUser($actor)->authorize('analytics.snapshots.record');

        return DB::transaction(function () use ($actor, $metric, $input): array {
            if ($metric->status !== 'published') {
                throw ValidationException::withMessages(['metric' => 'Only a published metric definition may produce snapshots.']);
            }
            if ((int) $input['cohort_size'] < (int) $metric->minimum_cohort_size) {
                throw ValidationException::withMessages(['cohort_size' => 'Metric privacy minimum cohort size was not met.']);
            }
            if ((int) $input['denominator'] < 1 || (int) $input['numerator'] > (int) $input['denominator']) {
                throw ValidationException::withMessages(['denominator' => 'Analytics numerator and denominator are inconsistent.']);
            }

            $expectedBasisPoints = intdiv((int) $input['numerator'] * 10000, (int) $input['denominator']);
            if ($expectedBasisPoints !== (int) $input['value_basis_points']) {
                throw ValidationException::withMessages(['value_basis_points' => 'Metric value does not match fixed-point source arithmetic.']);
            }

            $existing = AnalyticsSnapshot::query()->where('snapshot_key', $input['snapshot_key'])->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->input_checksum, $input['input_checksum'])) {
                    throw ValidationException::withMessages(['snapshot_key' => 'Snapshot identity was replayed with different evidence.']);
                }

                return ['snapshot' => $existing, 'replayed' => true];
            }

            $snapshot = AnalyticsSnapshot::query()->create([
                'analytics_metric_definition_id' => $metric->getKey(),
                'snapshot_key' => $input['snapshot_key'],
                'window_starts_at' => $input['window_starts_at'],
                'window_ends_at' => $input['window_ends_at'],
                'slice_reference_hash' => $input['slice_reference_hash'],
                'numerator' => $input['numerator'],
                'denominator' => $input['denominator'],
                'value_basis_points' => $input['value_basis_points'],
                'cohort_size' => $input['cohort_size'],
                'input_checksum' => $input['input_checksum'],
                'computed_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $snapshot->tenant_id,
                'actor_id' => $actor->getKey(),
                'action' => 'intelligence.analytics.snapshot_recorded',
                'aggregate_type' => 'analytics_snapshot',
                'aggregate_id' => $snapshot->getKey(),
                'after' => ['metric_key' => $metric->metric_key, 'value_basis_points' => $snapshot->value_basis_points],
                'metadata' => ['input_checksum' => $snapshot->input_checksum],
                'occurred_at' => now(),
            ]);

            return ['snapshot' => $snapshot, 'replayed' => false];
        }, attempts: 3);
    }
}
