<?php

namespace App\Domain\Operations\Actions;

use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\LibraryCirculationRule;
use App\Domain\Operations\Models\LibraryItem;
use App\Domain\Operations\Models\LibraryLoan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ManageLibraryCirculationRules
{
    /** @return Builder<LibraryCirculationRule> */
    public function rules(User $actor): Builder
    {
        Gate::forUser($actor)->authorize('operations.library.read');

        return LibraryCirculationRule::query()->where(app(ManageLibraryCategories::class)->scope());
    }

    /** @param array<string, mixed> $input */
    public function save(User $actor, array $input): LibraryCirculationRule
    {
        Gate::forUser($actor)->authorize('operations.library.categories.manage');
        $categories = app(ManageLibraryCategories::class);
        $scope = $categories->scope();

        return DB::transaction(function () use ($actor, $input, $categories, $scope): LibraryCirculationRule {
            $categories->categories()->lockForUpdate()->findOrFail($input['library_category_id']);
            $key = [...$scope, 'library_category_id' => $input['library_category_id'], 'borrower_type' => $input['borrower_type']];
            $rule = LibraryCirculationRule::query()->firstOrNew($key);
            $rule->fill(collect($input)->only(['loan_days', 'max_active_loans', 'grace_days', 'daily_fine_minor', 'max_fine_minor', 'currency'])->all());
            if (! $rule->exists || $rule->isDirty()) {
                $rule->save();
                AuditEvent::query()->create([
                    'tenant_id' => $scope['tenant_id'],
                    'actor_id' => $actor->getKey(),
                    'action' => 'operations.library.circulation_rule_saved',
                    'aggregate_type' => 'library_circulation_rule',
                    'aggregate_id' => $rule->getKey(),
                    'after' => $rule->getAttributes(),
                    'occurred_at' => now(),
                ]);
            }

            return $rule;
        }, attempts: 3);
    }

    /** @param array<string, mixed> $input
     * @return array<string, mixed>|null
     */
    public function enforceIssue(LibraryItem $item, array $input): ?array
    {
        $scope = app(ManageLibraryCategories::class)->scope();
        if ($item->institution_id !== $scope['institution_id'] || ($item->campus_id !== null && $item->campus_id !== $scope['campus_id'])) {
            abort(404);
        }
        if ($item->library_category_id === null) {
            return null;
        }

        $rule = LibraryCirculationRule::query()->where($scope)
            ->where('library_category_id', $item->library_category_id)
            ->where('borrower_type', $input['borrower_type'])->first();
        if ($rule === null) {
            return null;
        }

        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$scope['tenant_id'].':library-borrower:'.$input['borrower_type'].':'.$input['borrower_id']]);
        $active = LibraryLoan::query()->where('borrower_type', $input['borrower_type'])
            ->where('borrower_id', $input['borrower_id'])->whereIn('status', ['issued', 'overdue'])
            ->whereIn('library_item_id', LibraryItem::query()->where($scope)->where('library_category_id', $item->library_category_id)->select('id'))->count();
        if ($active >= (int) $rule->max_active_loans) {
            throw ValidationException::withMessages(['borrower_id' => 'The circulation rule loan limit has been reached.']);
        }

        $issued = CarbonImmutable::parse($input['issued_at']);
        if (! CarbonImmutable::parse($input['due_at'])->equalTo($issued->addDays((int) $rule->loan_days))) {
            throw ValidationException::withMessages(['due_at' => 'Due date must match the configured loan period.']);
        }

        return $rule->only(['id', 'loan_days', 'max_active_loans', 'grace_days', 'daily_fine_minor', 'max_fine_minor', 'currency']);
    }

    public function fine(LibraryLoan $loan, string $returnedAt): int
    {
        $snapshot = $loan->circulation_rule_snapshot;
        if (! is_array($snapshot)) {
            throw ValidationException::withMessages(['loan' => 'No circulation rule was captured for this loan.']);
        }

        $due = CarbonImmutable::parse($loan->due_at)->addDays((int) $snapshot['grace_days']);
        $returned = CarbonImmutable::parse($returnedAt);
        $seconds = max(0, $returned->getTimestamp() - $due->getTimestamp());
        $days = intdiv($seconds + 86399, 86400);

        return (int) min((int) $snapshot['max_fine_minor'], $days * (int) $snapshot['daily_fine_minor']);
    }
}
