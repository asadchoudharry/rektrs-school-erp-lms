<?php

namespace App\Http\Controllers\Api\V1\Finance;

use App\Contracts\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class AdmissionsFinanceWorkspaceContextController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $actor = $request->user();
        $gate = Gate::forUser($actor);
        abort_unless(
            $gate->allows('admissions.applications.read') || $gate->allows('finance.family_accounts.read'),
            Response::HTTP_FORBIDDEN,
        );

        $context = app(TenantContext::class);
        $tenantId = $context->tenantId();
        $institutionId = $context->institutionId();
        $campusId = $context->campusId();
        $academicSessionId = $context->academicSessionId();
        abort_unless(is_string($institutionId), 422, 'Institution context is required.');
        abort_unless(is_string($campusId), 422, 'Campus context is required.');
        abort_unless(is_string($academicSessionId), 422, 'Academic session context is required.');

        $session = DB::table('academic_sessions')
            ->where('tenant_id', $tenantId)
            ->where('institution_id', $institutionId)
            ->where('campus_id', $campusId)
            ->where('id', $academicSessionId)
            ->select(['id', 'code', 'name', 'starts_on', 'ends_on', 'status', 'is_current'])
            ->first();
        abort_unless($session !== null, 422, 'Academic session is unavailable in the active school context.');

        $campaigns = $gate->allows('admissions.applications.read')
            ? DB::table('admission_campaigns')
                ->where('tenant_id', $tenantId)
                ->where('institution_id', $institutionId)
                ->where('academic_session_id', $academicSessionId)
                ->where(fn (Builder $query): Builder => $query->where('campus_id', $campusId)->orWhereNull('campus_id'))
                ->whereIn('status', ['active', 'open'])
                ->select(['id', 'name', 'code', 'opens_on', 'closes_on', 'status'])
                ->orderBy('opens_on')
                ->get()
            : collect();

        $capabilities = [
            'submit_application' => $gate->allows('admissions.applications.create'),
            'decide_application' => $gate->allows('admissions.applications.decide'),
            'convert_application' => $gate->allows('admissions.applications.decide')
                && $gate->allows('sis.students.enroll')
                && $gate->allows('finance.family_accounts.manage'),
            'read_fee_plans' => $gate->allows('finance.fee_plans.read'),
            'publish_fee_plan' => $gate->allows('finance.fee_plans.publish'),
            'assign_fee_plan' => $gate->allows('finance.fee_assignments.manage'),
            'post_invoice' => $gate->allows('finance.invoices.post'),
            'collect_payment' => $gate->allows('finance.payments.collect'),
            'read_adjustments' => $gate->allows('finance.adjustments.read'),
            'decide_concession' => $gate->allows('finance.concessions.decide'),
            'decide_refund' => $gate->allows('finance.refunds.decide'),
            'read_operations' => $gate->allows('finance.operations.read'),
            'queue_receipt' => $gate->allows('finance.receipts.generate'),
            'manage_reminders' => $gate->allows('finance.reminders.manage'),
            'approve_reminders' => $gate->allows('finance.reminders.approve'),
            'request_period_close' => $gate->allows('finance.accounting_periods.request_close'),
            'decide_period_close' => $gate->allows('finance.accounting_periods.close'),
            'queue_export' => $gate->allows('finance.exports.generate'),
        ];

        $requiredSequences = [];
        if ($capabilities['submit_application']) {
            $requiredSequences['ADMISSION_APPLICATION'] = ['institution', $institutionId];
        }
        if ($capabilities['convert_application']) {
            $requiredSequences['STUDENT'] = ['tenant', $tenantId];
            $requiredSequences['HOUSEHOLD'] = ['tenant', $tenantId];
            $requiredSequences['FAMILY_ACCOUNT'] = ['tenant', $tenantId];
        }
        if ($capabilities['post_invoice']) {
            $requiredSequences['FINANCE_INVOICE'] = ['institution', $institutionId];
        }
        if ($capabilities['collect_payment']) {
            $requiredSequences['FINANCE_RECEIPT'] = ['institution', $institutionId];
        }

        $sequences = collect();
        foreach ($requiredSequences as $code => [$scopeType, $scopeId]) {
            $row = DB::table('tenant_number_sequences')
                ->where('tenant_id', $tenantId)
                ->where('sequence_code', $code)
                ->where('scope_type', $scopeType)
                ->where('scope_id', $scopeId)
                ->where('status', 'active')
                ->select(['id', 'sequence_code'])
                ->first();
            if ($row !== null) {
                $sequences->put($code, ['id' => $row->id, 'code' => $row->sequence_code]);
            }
        }

        return response()->json(['data' => [
            'type' => 'admissions_finance_workspace_contexts',
            'id' => $institutionId.':'.$campusId.':'.$academicSessionId,
            'attributes' => [
                'academic_session' => $session,
                'admission_campaigns' => $campaigns,
                'number_sequences' => $sequences,
                'capabilities' => $capabilities,
            ],
        ]]);
    }
}
