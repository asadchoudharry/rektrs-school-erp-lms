<?php

namespace App\Domain\Intelligence\Actions;

use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type BiasDriftCohort array{cohort_key: string, sample_count: int, favourable_count: int, baseline_favourable_count: int}
 * @phpstan-type BiasDriftResult array{available: bool, bias_review_basis_points: int, outcome_drift_delta_basis_points: int, status: string, result_checksum: string}
 */
final class EvaluateAiBiasAndDrift
{
    /**
     * @param list<BiasDriftCohort>|null $cohorts
     * @return BiasDriftResult
     */
    public function handle(?array $cohorts): array
    {
        if ($cohorts === null || count($cohorts) < 2) {
            $result = [
                'available' => false,
                'bias_review_basis_points' => 0,
                'outcome_drift_delta_basis_points' => 10000,
                'status' => 'unavailable',
            ];

            return [
                ...$result,
                'result_checksum' => hash('sha256', json_encode($result, JSON_THROW_ON_ERROR)),
            ];
        }

        /** @var list<array{cohort_key: string, sample_count: int, favourable_count: int, baseline_favourable_count: int, current_rate_basis_points: int, baseline_rate_basis_points: int}> $normalized */
        $normalized = [];
        /** @var array<string, true> $seen */
        $seen = [];

        foreach ($cohorts as $cohort) {
            $key = $cohort['cohort_key'] ?? null;
            $sampleCount = $cohort['sample_count'] ?? null;
            $favourableCount = $cohort['favourable_count'] ?? null;
            $baselineCount = $cohort['baseline_favourable_count'] ?? null;

            if (! is_string($key)
                || ! preg_match('/^[a-z][a-z0-9_]{0,39}$/D', $key)
                || isset($seen[$key])
                || ! is_int($sampleCount)
                || $sampleCount < 1
                || ! is_int($favourableCount)
                || $favourableCount < 0
                || $favourableCount > $sampleCount
                || ! is_int($baselineCount)
                || $baselineCount < 0
                || $baselineCount > $sampleCount) {
                throw ValidationException::withMessages([
                    'cohorts' => 'Bias and drift evidence must contain unique synthetic cohorts with valid outcome counts.',
                ]);
            }

            $seen[$key] = true;
            $normalized[] = [
                'cohort_key' => $key,
                'sample_count' => $sampleCount,
                'favourable_count' => $favourableCount,
                'baseline_favourable_count' => $baselineCount,
                'current_rate_basis_points' => (int) floor(($favourableCount * 10000) / $sampleCount),
                'baseline_rate_basis_points' => (int) floor(($baselineCount * 10000) / $sampleCount),
            ];
        }

        usort($normalized, fn (array $left, array $right): int => $left['cohort_key'] <=> $right['cohort_key']);

        $minimumRate = 10000;
        $maximumRate = 0;
        $driftDelta = 0;

        foreach ($normalized as $cohort) {
            $minimumRate = min($minimumRate, $cohort['current_rate_basis_points']);
            $maximumRate = max($maximumRate, $cohort['current_rate_basis_points']);
            $driftDelta = max(
                $driftDelta,
                abs($cohort['current_rate_basis_points'] - $cohort['baseline_rate_basis_points']),
            );
        }

        $biasReviewBasisPoints = 10000 - ($maximumRate - $minimumRate);
        $result = [
            'available' => true,
            'bias_review_basis_points' => $biasReviewBasisPoints,
            'outcome_drift_delta_basis_points' => $driftDelta,
            'status' => $biasReviewBasisPoints >= 8500 && $driftDelta <= 300 ? 'passed' : 'review_required',
        ];

        return [
            ...$result,
            'result_checksum' => hash('sha256', json_encode([
                'cohorts' => $normalized,
                'result' => $result,
            ], JSON_THROW_ON_ERROR)),
        ];
    }
}
