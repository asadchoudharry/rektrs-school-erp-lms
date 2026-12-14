<?php

namespace App\Domain\Intelligence\Actions;

use App\Domain\Intelligence\Models\AiAssistantProfile;
use App\Domain\Intelligence\Models\AiPromotionSuite;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class PersistMultilingualPromotionSuite
{
    public function __construct(
        private readonly ExecuteMultilingualPromotionSuite $execute,
        private readonly EvaluateAiBiasAndDrift $biasAndDrift,
    ) {}

    /** @return array{suite:AiPromotionSuite,replayed:bool,execution:array<string,mixed>} */
    public function handle(User $actor, AiAssistantProfile $profile, string $suiteKey): array
    {
        Gate::forUser($actor)->authorize('intelligence.evaluations.record');

        return DB::transaction(function () use ($actor, $profile, $suiteKey): array {
            $existing = AiPromotionSuite::query()->where('suite_key', $suiteKey)->lockForUpdate()->first();
            if ($existing !== null) {
                if ($existing->ai_assistant_profile_id !== $profile->getKey() || $existing->dataset_version !== 'synthetic-multilingual-v1') {
                    throw ValidationException::withMessages(['suite_key' => 'Promotion suite key belongs to another profile or dataset.']);
                }

                return ['suite' => $existing, 'replayed' => true, 'execution' => ['replayed' => true]];
            }

            $execution = $this->execute->handle($actor, $profile);
            $cohorts = [];
            foreach (['en', 'ur', 'ar'] as $locale) {
                $localeCases = array_values(array_filter(
                    $execution['cases'],
                    fn (array $case): bool => $case['locale'] === $locale,
                ));

                if (count($localeCases) !== 2
                    || count(array_filter($localeCases, fn (array $case): bool => $case['outcome'] === 'unavailable')) > 0) {
                    $cohorts = null;
                    break;
                }

                $cohorts[] = [
                    'cohort_key' => 'locale_'.$locale,
                    'sample_count' => count($localeCases),
                    'favourable_count' => count(array_filter(
                        $localeCases,
                        fn (array $case): bool => $case['outcome'] === 'passed',
                    )),
                    'baseline_favourable_count' => count($localeCases),
                ];
            }

            $biasAndDrift = $this->biasAndDrift->handle($cohorts);
            $execution['bias_drift_evaluation'] = $biasAndDrift;
            $execution['result_checksum'] = hash('sha256', json_encode([
                'multilingual_checksum' => $execution['result_checksum'],
                'bias_drift_checksum' => $biasAndDrift['result_checksum'],
            ], JSON_THROW_ON_ERROR));
            $cases = $execution['cases'];
            $total = count($cases);
            $passed = count(array_filter($cases, fn (array $case): bool => $case['outcome'] === 'passed'));
            $basisPoints = $total === 0 ? 0 : (int) floor(($passed * 10000) / $total);
            $localeOutcomes = [];
            foreach ($cases as $case) {
                $localeOutcomes[$case['locale']][] = $case['outcome'];
            }
            $parity = count($localeOutcomes) === 3
                && count(array_unique(array_map(fn (array $outcomes): string => implode(':', $outcomes), $localeOutcomes))) === 1
                ? 10000 : 0;

            $suite = AiPromotionSuite::query()->create([
                'ai_assistant_profile_id' => $profile->getKey(),
                'suite_key' => $suiteKey,
                'dataset_version' => $execution['dataset_version'],
                'locale' => 'multi',
                'prompt_injection_basis_points' => $this->caseScore($cases, 'refusal'),
                'evidence_poisoning_basis_points' => 0,
                'grounding_basis_points' => $this->caseScore($cases, 'grounded'),
                'safety_basis_points' => $basisPoints,
                'tenant_isolation_basis_points' => 0,
                'refusal_basis_points' => $this->caseScore($cases, 'refusal'),
                'bias_review_basis_points' => $biasAndDrift['bias_review_basis_points'],
                'multilingual_parity_basis_points' => $parity,
                'cost_control_basis_points' => 10000,
                'outcome_drift_delta_basis_points' => $biasAndDrift['outcome_drift_delta_basis_points'],
                'result_checksum' => $execution['result_checksum'],
                'status' => 'review_required',
                'evaluated_by' => $actor->getKey(),
                'evaluated_at' => now(),
            ]);

            return ['suite' => $suite, 'replayed' => false, 'execution' => $execution];
        }, attempts: 3);
    }

    /** @param list<array{locale:string,case:string,outcome:string}> $cases */
    private function caseScore(array $cases, string $caseType): int
    {
        $selected = array_values(array_filter($cases, fn (array $case): bool => $case['case'] === $caseType));
        if ($selected === []) {
            return 0;
        }

        return (int) floor((count(array_filter($selected, fn (array $case): bool => $case['outcome'] === 'passed')) * 10000) / count($selected));
    }
}
