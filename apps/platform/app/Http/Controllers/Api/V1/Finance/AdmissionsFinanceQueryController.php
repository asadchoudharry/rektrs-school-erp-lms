<?php

namespace App\Http\Controllers\Api\V1\Finance;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Sis\Models\SisPortalIdentity;
use App\Http\Controllers\Controller;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class AdmissionsFinanceQueryController extends Controller
{
    public function admissionsOverview(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('admissions.applications.read');
        $scope = $this->context();
        $query = $this->admissionScope($scope);
        $statusCounts = (clone $query)->select('status')->selectRaw('COUNT(*) as aggregate')
            ->groupBy('status')->pluck('aggregate', 'status');

        return response()->json(['data' => [
            'type' => 'admissions_overviews',
            'id' => $scope['campus_id'].':'.$scope['academic_session_id'],
            'attributes' => [
                'role_scope' => 'institution',
                'total' => (clone $query)->count(),
                'submitted_last_7_days' => (clone $query)->where('submitted_at', '>=', now()->subDays(7))->count(),
                'status_counts' => $statusCounts->map(fn ($value): int => (int) $value),
                'source_counts' => (clone $query)->select('source')->selectRaw('COUNT(*) as aggregate')
                    ->groupBy('source')->pluck('aggregate', 'source')->map(fn ($value): int => (int) $value),
                'decision_ready' => (clone $query)->whereIn('status', ['under_review', 'interview', 'waitlisted', 'offered'])->count(),
                'capabilities' => $this->capabilities($request),
            ],
        ]]);
    }

    public function applications(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('admissions.applications.read');
        $scope = $this->context();
        $validated = validator($request->query(), [
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['submitted', 'under_review', 'interview', 'waitlisted', 'offered', 'rejected', 'accepted', 'enrolled', 'expired', 'withdrawn'])],
            'source' => ['nullable', 'string', 'max:48'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
        ])->validate();
        $page = (int) ($validated['page'] ?? 1);
        $perPage = (int) ($validated['per_page'] ?? 25);
        $query = $this->admissionScope($scope)
            ->leftJoin('academic_classes as classes', 'classes.id', '=', 'admission_applications.academic_class_id');
        if (isset($validated['status'])) {
            $query->where('admission_applications.status', $validated['status']);
        }
        if (isset($validated['source'])) {
            $query->where('admission_applications.source', $validated['source']);
        }
        if (isset($validated['q'])) {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $validated['q']).'%';
            $query->where(function (Builder $query) use ($term): void {
                $query->whereLike('admission_applications.application_number', $term)
                    ->orWhereLike('admission_applications.applicant_name', $term)
                    ->orWhereLike('admission_applications.guardian_name', $term);
            });
        }
        $total = (clone $query)->count('admission_applications.id');
        $applications = $query->select([
            'admission_applications.id', 'admission_applications.application_number',
            'admission_applications.applicant_name', 'admission_applications.date_of_birth',
            'admission_applications.guardian_name', 'admission_applications.source',
            'admission_applications.status', 'admission_applications.score_basis_points',
            'admission_applications.document_checklist', 'admission_applications.submitted_at',
            'admission_applications.decided_at', 'admission_applications.converted_student_id',
            'classes.code as class_code', 'classes.name as class_name',
        ])->orderByRaw("CASE WHEN admission_applications.status IN ('submitted', 'under_review', 'interview', 'waitlisted', 'offered', 'accepted') THEN 0 ELSE 1 END")
            ->orderByDesc('admission_applications.submitted_at')
            ->offset(($page - 1) * $perPage)->limit($perPage)->get();
        $ids = $applications->pluck('id');
        $events = $ids->isEmpty() ? collect() : DB::table('admission_application_events')
            ->whereIn('admission_application_id', $ids)
            ->select(['id', 'admission_application_id', 'from_status', 'to_status', 'reason', 'occurred_at'])
            ->orderBy('occurred_at')->get()->groupBy('admission_application_id');

        return response()->json([
            'data' => $applications->map(fn ($row): array => [
                'type' => 'admission_applications',
                'id' => $row->id,
                'attributes' => [
                    ...((array) $row),
                    'document_checklist' => $this->jsonArray($row->document_checklist),
                    'events' => ($events->get($row->id) ?? collect())->values(),
                ],
            ])->values(),
            'meta' => $this->pageMeta($page, $perPage, $total),
        ]);
    }

    public function financeOverview(Request $request): JsonResponse
    {
        $scope = $this->familyScope($request);
        $accountIds = $scope['account_ids'];
        $documents = DB::table('finance_documents')->whereIn('family_account_id', $accountIds)
            ->where('institution_id', $scope['institution_id']);
        $payments = DB::table('finance_payments')->whereIn('family_account_id', $accountIds)
            ->where('institution_id', $scope['institution_id']);

        return response()->json(['data' => [
            'type' => 'finance_overviews',
            'id' => $scope['institution_id'].':'.$scope['role_scope'],
            'attributes' => [
                'role_scope' => $scope['role_scope'],
                'family_accounts' => count($accountIds),
                'invoices' => (clone $documents)->count(),
                'billed_minor' => (int) (clone $documents)->sum('total_minor'),
                'open_minor' => (int) (clone $documents)->sum('open_minor'),
                'overdue_documents' => (clone $documents)->where('open_minor', '>', 0)->whereDate('due_on', '<', now()->toDateString())->count(),
                'collected_minor' => (int) (clone $payments)->where('status', 'posted')->sum('amount_minor'),
                'pending_adjustments' => $scope['role_scope'] === 'institution'
                    ? DB::table('fee_concessions')->whereIn('family_account_id', $accountIds)->where('status', 'pending')->count()
                        + DB::table('finance_refunds')->whereIn('finance_payment_id', (clone $payments)->select('id'))->where('status', 'pending')->count()
                    : 0,
                'capabilities' => $this->capabilities($request),
            ],
        ]]);
    }

    public function feePlans(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('finance.fee_plans.read');
        $scope = $this->context();
        $validated = validator($request->query(), [
            'status' => ['nullable', 'string', 'max:24'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
        ])->validate();
        $page = (int) ($validated['page'] ?? 1);
        $perPage = (int) ($validated['per_page'] ?? 25);
        $query = DB::table('fee_plans')->where('institution_id', $scope['institution_id'])
            ->where('academic_session_id', $scope['academic_session_id'])
            ->where(fn (Builder $query) => $query->where('campus_id', $scope['campus_id'])->orWhereNull('campus_id'));
        if (isset($validated['status'])) {
            $query->where('status', $validated['status']);
        }
        $total = (clone $query)->count();
        $plans = $query->select(['id', 'academic_class_id', 'name', 'code', 'currency', 'billing_frequency', 'status', 'version', 'published_at', 'created_at'])
            ->orderByDesc('created_at')->offset(($page - 1) * $perPage)->limit($perPage)->get();
        $ids = $plans->pluck('id');
        $lines = $ids->isEmpty() ? collect() : DB::table('fee_plan_lines')->whereIn('fee_plan_id', $ids)
            ->select(['id', 'fee_plan_id', 'fee_code', 'name', 'amount_minor', 'due_on', 'refundable', 'optional'])
            ->orderBy('fee_code')->get()->groupBy('fee_plan_id');
        $assignmentCounts = $ids->isEmpty() ? collect() : DB::table('fee_assignments')->whereIn('fee_plan_id', $ids)
            ->select('fee_plan_id')->selectRaw('COUNT(*) as aggregate')->groupBy('fee_plan_id')->pluck('aggregate', 'fee_plan_id');

        return response()->json([
            'data' => $plans->map(fn ($row): array => [
                'type' => 'fee_plans', 'id' => $row->id,
                'attributes' => [...((array) $row), 'lines' => ($lines->get($row->id) ?? collect())->values(), 'assignment_count' => (int) ($assignmentCounts[$row->id] ?? 0)],
            ])->values(),
            'meta' => $this->pageMeta($page, $perPage, $total),
        ]);
    }

    public function familyAccounts(Request $request): JsonResponse
    {
        $scope = $this->familyScope($request);
        $validated = validator($request->query(), [
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'max:24'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
        ])->validate();
        $page = (int) ($validated['page'] ?? 1);
        $perPage = (int) ($validated['per_page'] ?? 25);
        $documents = DB::table('finance_documents')->select('family_account_id')
            ->selectRaw('COUNT(*) as invoice_count, COALESCE(SUM(total_minor), 0) as billed_minor, COALESCE(SUM(open_minor), 0) as open_minor')
            ->selectRaw('SUM(CASE WHEN open_minor > 0 AND due_on < CURRENT_DATE THEN 1 ELSE 0 END) as overdue_count')
            ->groupBy('family_account_id');
        $payments = DB::table('finance_payments')->where('status', 'posted')->select('family_account_id')
            ->selectRaw('COALESCE(SUM(amount_minor), 0) as collected_minor')->groupBy('family_account_id');
        $query = DB::table('family_accounts as accounts')
            ->leftJoin('households', 'households.id', '=', 'accounts.household_id')
            ->leftJoinSub($documents, 'document_summary', 'document_summary.family_account_id', '=', 'accounts.id')
            ->leftJoinSub($payments, 'payment_summary', 'payment_summary.family_account_id', '=', 'accounts.id')
            ->where('accounts.institution_id', $scope['institution_id'])->whereIn('accounts.id', $scope['account_ids']);
        if (isset($validated['status'])) {
            $query->where('accounts.status', $validated['status']);
        }
        if (isset($validated['q'])) {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $validated['q']).'%';
            $query->where(fn (Builder $query) => $query->whereLike('accounts.account_number', $term)->orWhereLike('households.display_name', $term));
        }
        $total = (clone $query)->count('accounts.id');
        $accounts = $query->select([
            'accounts.id', 'accounts.household_id', 'accounts.account_number', 'accounts.currency', 'accounts.status',
            'households.display_name', 'document_summary.invoice_count', 'document_summary.billed_minor',
            'document_summary.open_minor', 'document_summary.overdue_count', 'payment_summary.collected_minor',
        ])->orderByDesc(DB::raw('COALESCE(document_summary.open_minor, 0)'))
            ->offset(($page - 1) * $perPage)->limit($perPage)->get();
        $students = $this->accountStudents($accounts->pluck('id'));

        return response()->json([
            'data' => $accounts->map(fn ($row): array => [
                'type' => 'family_accounts', 'id' => $row->id,
                'attributes' => [
                    ...((array) $row),
                    'invoice_count' => (int) ($row->invoice_count ?? 0),
                    'billed_minor' => (int) ($row->billed_minor ?? 0),
                    'open_minor' => (int) ($row->open_minor ?? 0),
                    'overdue_count' => (int) ($row->overdue_count ?? 0),
                    'collected_minor' => (int) ($row->collected_minor ?? 0),
                    'students' => ($students->get($row->id) ?? collect())->values(),
                    'role_scope' => $scope['role_scope'],
                ],
            ])->values(),
            'meta' => $this->pageMeta($page, $perPage, $total),
        ]);
    }

    public function familyAccount(Request $request, string $account): JsonResponse
    {
        $scope = $this->familyScope($request);
        abort_unless(in_array($account, $scope['account_ids'], true), 404, 'Family account not found in the authorized scope.');
        $accountRow = DB::table('family_accounts as accounts')->leftJoin('households', 'households.id', '=', 'accounts.household_id')
            ->where('accounts.id', $account)->where('accounts.institution_id', $scope['institution_id'])
            ->select(['accounts.id', 'accounts.household_id', 'accounts.account_number', 'accounts.currency', 'accounts.status', 'accounts.credit_limit_minor', 'households.display_name'])->first();
        abort_unless($accountRow !== null, 404, 'Family account not found in the authorized scope.');
        $documents = DB::table('finance_documents')->where('family_account_id', $account)
            ->select(['id', 'student_id', 'document_number', 'document_type', 'currency', 'total_minor', 'open_minor', 'status', 'issued_on', 'due_on'])
            ->orderByDesc('issued_on')->limit(100)->get();
        $documentIds = $documents->pluck('id');
        $lines = $documentIds->isEmpty() ? collect() : DB::table('finance_document_lines')->whereIn('finance_document_id', $documentIds)
            ->select(['id', 'finance_document_id', 'line_code', 'description', 'quantity_scaled', 'unit_amount_minor', 'discount_minor', 'tax_minor', 'line_total_minor'])
            ->orderBy('created_at')->get()->groupBy('finance_document_id');
        $payments = DB::table('finance_payments')->where('family_account_id', $account)
            ->select(['id', 'receipt_number', 'provider', 'channel', 'currency', 'amount_minor', 'unallocated_minor', 'status', 'received_at'])
            ->orderByDesc('received_at')->limit(100)->get();
        $paymentIds = $payments->pluck('id');
        $allocations = $paymentIds->isEmpty() ? collect() : DB::table('finance_payment_allocations')->whereIn('finance_payment_id', $paymentIds)
            ->select(['id', 'finance_payment_id', 'finance_document_id', 'amount_minor'])->get()->groupBy('finance_payment_id');
        $ledger = DB::table('finance_ledger_entries')->where('family_account_id', $account)
            ->select(['id', 'finance_document_id', 'entry_number', 'entry_type', 'debit_minor', 'credit_minor', 'currency', 'description', 'posted_at'])
            ->orderByDesc('posted_at')->limit(250)->get();

        return response()->json(['data' => [
            'type' => 'family_account_details', 'id' => $account,
            'attributes' => [
                ...((array) $accountRow),
                'role_scope' => $scope['role_scope'],
                'students' => ($this->accountStudents(collect([$account]))->get($account) ?? collect())->values(),
                'documents' => $documents->map(fn ($row): array => [...((array) $row), 'lines' => ($lines->get($row->id) ?? collect())->values()])->values(),
                'payments' => $payments->map(fn ($row): array => [...((array) $row), 'allocations' => ($allocations->get($row->id) ?? collect())->values()])->values(),
                'ledger_entries' => $ledger,
                'capabilities' => $this->capabilities($request),
            ],
        ]]);
    }

    public function adjustments(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('finance.adjustments.read');
        $scope = $this->context();
        $accountIds = DB::table('family_accounts')->where('institution_id', $scope['institution_id'])->pluck('id');
        $concessions = DB::table('fee_concessions as adjustments')->join('family_accounts as accounts', 'accounts.id', '=', 'adjustments.family_account_id')
            ->leftJoin('households', 'households.id', '=', 'accounts.household_id')->whereIn('adjustments.family_account_id', $accountIds)
            ->select(['adjustments.id', 'adjustments.family_account_id', 'adjustments.finance_document_id', 'adjustments.concession_type as type', 'adjustments.amount_minor', 'adjustments.reason', 'adjustments.status', 'adjustments.created_at', 'accounts.account_number', 'households.display_name'])
            ->orderByRaw("CASE WHEN adjustments.status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('adjustments.created_at')->limit(100)->get();
        $refunds = DB::table('finance_refunds as adjustments')->join('finance_payments as payments', 'payments.id', '=', 'adjustments.finance_payment_id')
            ->join('family_accounts as accounts', 'accounts.id', '=', 'payments.family_account_id')->leftJoin('households', 'households.id', '=', 'accounts.household_id')
            ->whereIn('payments.family_account_id', $accountIds)
            ->select(['adjustments.id', 'payments.family_account_id', 'adjustments.finance_payment_id', 'adjustments.amount_minor', 'adjustments.reason', 'adjustments.status', 'adjustments.created_at', 'accounts.account_number', 'households.display_name'])
            ->orderByRaw("CASE WHEN adjustments.status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('adjustments.created_at')->limit(100)->get()
            ->map(fn ($row): array => [...((array) $row), 'type' => 'refund'])->values();

        return response()->json(['data' => [
            'type' => 'finance_adjustment_views', 'id' => $scope['institution_id'],
            'attributes' => ['role_scope' => 'institution', 'concessions' => $concessions, 'refunds' => $refunds, 'capabilities' => $this->capabilities($request)],
        ]]);
    }

    public function operations(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('finance.operations.read');
        $scope = $this->context();
        $institution = fn (Builder $query): Builder => $query->where('institution_id', $scope['institution_id'])
            ->where(fn (Builder $query) => $query->where('campus_id', $scope['campus_id'])->orWhereNull('campus_id'));
        $gateways = $institution(DB::table('payment_gateway_profiles'))
            ->select(['id', 'provider', 'mode', 'status', 'allowed_currencies', 'capabilities', 'configuration_version', 'verified_at'])->orderBy('provider')->get()
            ->map(fn ($row): array => [...((array) $row), 'allowed_currencies' => $this->jsonArray($row->allowed_currencies), 'capabilities' => $this->jsonArray($row->capabilities)])->values();
        $reminders = $institution(DB::table('fee_reminder_campaigns'))
            ->select(['id', 'name', 'channel', 'template_key', 'consent_basis', 'timezone', 'quiet_hours_start', 'quiet_hours_end', 'status', 'scheduled_for', 'created_at'])
            ->orderByDesc('created_at')->limit(100)->get();
        $periods = $institution(DB::table('finance_accounting_periods'))
            ->select(['id', 'period_code', 'starts_on', 'ends_on', 'currency', 'status', 'debit_control_minor', 'credit_control_minor', 'open_receivable_minor', 'close_requested_at', 'closed_at'])
            ->orderByDesc('starts_on')->limit(36)->get();
        $exports = $institution(DB::table('finance_export_jobs'))
            ->select(['id', 'export_type', 'format', 'purpose', 'status', 'artifact_checksum', 'artifact_mime', 'artifact_size_bytes', 'expires_at', 'completed_at', 'failed_at', 'failure_code', 'created_at'])
            ->orderByDesc('created_at')->limit(100)->get();
        $receipts = $institution(DB::table('finance_receipt_jobs'))
            ->select(['id', 'finance_payment_id', 'format', 'locale', 'purpose', 'status', 'artifact_checksum', 'artifact_mime', 'artifact_size_bytes', 'expires_at', 'completed_at', 'failed_at', 'failure_code', 'created_at'])
            ->orderByDesc('created_at')->limit(100)->get();

        return response()->json(['data' => [
            'type' => 'finance_operation_views', 'id' => $scope['institution_id'].':'.$scope['campus_id'],
            'attributes' => ['role_scope' => 'institution', 'gateway_profiles' => $gateways, 'reminder_campaigns' => $reminders, 'accounting_periods' => $periods, 'export_jobs' => $exports, 'receipt_jobs' => $receipts, 'capabilities' => $this->capabilities($request)],
        ]]);
    }

    /** @return array{institution_id:string,campus_id:string,academic_session_id:string} */
    private function context(): array
    {
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId();
        $campusId = $context->campusId();
        $academicSessionId = $context->academicSessionId();
        abort_unless(is_string($institutionId), 422, 'Institution context is required.');
        abort_unless(is_string($campusId), 422, 'Campus context is required.');
        abort_unless(is_string($academicSessionId), 422, 'Academic session context is required.');

        return ['institution_id' => $institutionId, 'campus_id' => $campusId, 'academic_session_id' => $academicSessionId];
    }

    /** @param array{institution_id:string,campus_id:string,academic_session_id:string} $scope */
    private function admissionScope(array $scope): Builder
    {
        return DB::table('admission_applications')->where('admission_applications.institution_id', $scope['institution_id'])
            ->where('admission_applications.campus_id', $scope['campus_id'])
            ->whereIn('admission_applications.admission_campaign_id', DB::table('admission_campaigns')->select('id')
                ->where('institution_id', $scope['institution_id'])->where('academic_session_id', $scope['academic_session_id']));
    }

    /** @return array{institution_id:string,campus_id:string,academic_session_id:string,role_scope:string,account_ids:list<string>} */
    private function familyScope(Request $request): array
    {
        $scope = $this->context();
        if (Gate::forUser($request->user())->allows('finance.family_accounts.read')) {
            $scope['role_scope'] = 'institution';
            $scope['account_ids'] = DB::table('family_accounts')->where('institution_id', $scope['institution_id'])->pluck('id')->all();

            return $scope;
        }
        Gate::forUser($request->user())->authorize('sis.portal.self');
        $identity = SisPortalIdentity::query()->where('institution_id', $scope['institution_id'])
            ->where('user_id', $request->user()->getKey())->where('status', 'active')->firstOrFail();
        $householdId = $identity->role_type === 'student'
            ? DB::table('students')->where('id', $identity->student_id)->where('institution_id', $scope['institution_id'])->value('household_id')
            : DB::table('guardians')->where('id', $identity->guardian_id)->value('household_id');
        $scope['role_scope'] = $identity->role_type;
        $scope['account_ids'] = is_string($householdId)
            ? DB::table('family_accounts')->where('institution_id', $scope['institution_id'])->where('household_id', $householdId)->pluck('id')->all()
            : [];

        return $scope;
    }

    /**
     * @param  Collection<int,string>  $accountIds
     * @return Collection<array-key, Collection<int, non-empty-array<string, mixed>>>
     */
    private function accountStudents(Collection $accountIds): Collection
    {
        if ($accountIds->isEmpty()) {
            return collect();
        }

        return DB::table('family_accounts as accounts')->join('students', 'students.household_id', '=', 'accounts.household_id')
            ->whereIn('accounts.id', $accountIds)->select(['accounts.id as family_account_id', 'students.id', 'students.student_number', 'students.given_name', 'students.middle_name', 'students.family_name', 'students.status'])
            ->orderBy('students.given_name')->get()->map(fn ($row): array => [...((array) $row), 'name' => trim(implode(' ', array_filter([$row->given_name, $row->middle_name, $row->family_name])))])
            ->groupBy('family_account_id');
    }

    /** @return array<string,bool> */
    private function capabilities(Request $request): array
    {
        $gate = Gate::forUser($request->user());

        return [
            'submit_application' => $gate->allows('admissions.applications.create'),
            'decide_application' => $gate->allows('admissions.applications.decide'),
            'publish_fee_plan' => $gate->allows('finance.fee_plans.publish'),
            'post_invoice' => $gate->allows('finance.invoices.post'),
            'collect_payment' => $gate->allows('finance.payments.collect'),
            'decide_concession' => $gate->allows('finance.concessions.decide'),
            'decide_refund' => $gate->allows('finance.refunds.decide'),
            'queue_receipt' => $gate->allows('finance.receipts.generate'),
            'manage_reminders' => $gate->allows('finance.reminders.manage'),
            'close_period' => $gate->allows('finance.accounting_periods.close'),
            'queue_export' => $gate->allows('finance.exports.generate'),
        ];
    }

    /** @return list<mixed> */
    private function jsonArray(mixed $value): array
    {
        if (is_array($value)) {
            return array_values($value);
        }
        if (! is_string($value) || $value === '') {
            return [];
        }
        $decoded = json_decode($value, true);

        return is_array($decoded) ? array_values($decoded) : [];
    }

    /** @return array{page:int,per_page:int,total:int,last_page:int} */
    private function pageMeta(int $page, int $perPage, int $total): array
    {
        return ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => max(1, (int) ceil($total / $perPage))];
    }
}
