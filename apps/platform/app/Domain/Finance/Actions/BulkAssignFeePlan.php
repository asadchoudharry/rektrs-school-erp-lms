<?php

namespace App\Domain\Finance\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Finance\Models\FamilyAccount;
use App\Domain\Finance\Models\FeeAssignment;
use App\Domain\Finance\Models\FeePlan;
use App\Domain\Finance\Support\FeeAssignmentIdentityLock;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class BulkAssignFeePlan
{
    public function __construct(
        private readonly AssignFeePlan $assign,
        private readonly FeeAssignmentIdentityLock $identityLock,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{assignments:list<array{assignment:FeeAssignment,replayed:bool}>,created_count:int,replayed_count:int}
     */
    public function handle(User $actor, FeePlan $plan, array $input): array
    {
        Gate::forUser($actor)->authorize('finance.fee_assignments.manage');

        $items = $input['assignments'] ?? null;
        if (! is_array($items) || ! array_is_list($items) || count($items) < 1 || count($items) > 100) {
            throw ValidationException::withMessages([
                'assignments' => 'Select between 1 and 100 students or family accounts for one fee-assignment batch.',
            ]);
        }

        $assignmentHashes = [];
        $accountIds = [];
        $seenTargets = [];
        $validatedItems = [];
        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                throw ValidationException::withMessages([
                    "assignments.{$index}" => 'Every fee assignment must be an object.',
                ]);
            }

            $assignmentKey = trim((string) ($item['assignment_key'] ?? ''));
            if (strlen($assignmentKey) < 16 || strlen($assignmentKey) > 160) {
                throw ValidationException::withMessages([
                    "assignments.{$index}.assignment_key" => 'Assignment keys must contain between 16 and 160 characters.',
                ]);
            }

            $familyAccountId = (string) ($item['family_account_id'] ?? '');
            if ($familyAccountId === '') {
                throw ValidationException::withMessages([
                    "assignments.{$index}.family_account_id" => 'A family account is required.',
                ]);
            }

            $studentId = isset($item['student_id']) && $item['student_id'] !== ''
                ? (string) $item['student_id']
                : null;
            $target = $studentId === null
                ? 'family|'.$familyAccountId
                : 'student|'.$studentId;
            if (isset($seenTargets[$target])) {
                throw ValidationException::withMessages([
                    "assignments.{$index}" => 'A family/student target may appear only once in a fee-assignment batch.',
                ]);
            }
            $seenTargets[$target] = true;
            $assignmentHashes[] = hash('sha256', $assignmentKey);
            $accountIds[] = $familyAccountId;
            $validatedItems[] = $item;
        }

        if (count(array_unique($assignmentHashes)) !== count($assignmentHashes)) {
            throw ValidationException::withMessages([
                'assignments' => 'Every row must have a distinct assignment key.',
            ]);
        }

        $accountIds = array_values(array_unique($accountIds));
        sort($accountIds, SORT_STRING);
        $tenantId = app(TenantContext::class)->tenantId();

        return DB::transaction(function () use (
            $accountIds,
            $actor,
            $assignmentHashes,
            $validatedItems,
            $plan,
            $tenantId,
        ): array {
            // Lock all request identities first, then family accounts in UUID
            // order, then the plan. This prevents overlapping bulk batches from
            // acquiring the same lock set in different orders.
            $this->identityLock->lockHashes($tenantId, $assignmentHashes);

            $accounts = FamilyAccount::query()
                ->whereIn('id', $accountIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (FamilyAccount $account): string => (string) $account->getKey());

            if ($accounts->count() !== count($accountIds)) {
                throw ValidationException::withMessages([
                    'family_account_id' => 'One or more family accounts are unavailable in the active tenant.',
                ]);
            }

            $lockedPlan = FeePlan::query()
                ->whereKey($plan->getKey())
                ->lockForUpdate()
                ->first();

            if ($lockedPlan === null) {
                throw ValidationException::withMessages([
                    'fee_plan' => 'Fee plan is unavailable in the active tenant.',
                ]);
            }

            $results = [];
            $createdCount = 0;
            $replayedCount = 0;

            foreach ($validatedItems as $item) {
                $accountId = (string) $item['family_account_id'];
                $account = $accounts->get($accountId);
                if (! $account instanceof FamilyAccount) {
                    throw ValidationException::withMessages([
                        'family_account_id' => 'One or more family accounts are unavailable in the active tenant.',
                    ]);
                }

                $result = $this->assign->handle(
                    $actor,
                    $lockedPlan,
                    $account,
                    $item,
                );

                $results[] = [
                    'assignment' => $result['assignment'],
                    'replayed' => $result['replayed'],
                ];

                if ($result['replayed']) {
                    $replayedCount++;
                } else {
                    $createdCount++;
                }
            }

            return [
                'assignments' => $results,
                'created_count' => $createdCount,
                'replayed_count' => $replayedCount,
            ];
        }, attempts: 5);
    }
}
