<?php
namespace App\Http\Controllers\Api\V1\Operations;
use App\Contracts\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class StaffSelfServiceController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $context = app(TenantContext::class);
        $tenant = $context->tenantId();
        $institution = $context->institutionId();
        $campus = $context->campusId();
        abort_unless(is_string($tenant) && is_string($institution) && is_string($campus), 422);
        $employee = DB::table('employees')->where('tenant_id', $tenant)->where('institution_id', $institution)
            ->where(fn ($query) => $query->where('campus_id', $campus)->orWhereNull('campus_id'))
            ->where('user_id', $request->user()->getKey())->where('status', 'active')
            ->select(['id', 'employee_number', 'display_name', 'department_code', 'designation_code', 'employment_type', 'status', 'joined_on'])->first();
        abort_unless($employee !== null, 404, 'No active employee profile is linked to this account.');
        $membership = DB::table('tenant_memberships')->where('tenant_id', $tenant)->where('user_id', $request->user()->getKey())
            ->where('status', 'active')->value('id');
        $attendance = is_string($membership) ? DB::table('staff_attendance_entries as entries')
            ->join('staff_attendance_registers as registers', 'registers.id', '=', 'entries.staff_attendance_register_id')
            ->where('entries.tenant_id', $tenant)->where('entries.tenant_membership_id', $membership)
            ->where('registers.institution_id', $institution)->where('registers.campus_id', $campus)->where('registers.status', 'submitted')
            ->select(['entries.id', 'registers.attendance_on', 'entries.status', 'entries.late_minutes', 'entries.worked_minutes'])
            ->orderByDesc('registers.attendance_on')->limit(90)->get() : collect();
        $leave = DB::table('employee_leave_requests')->where('tenant_id', $tenant)->where('employee_id', $employee->id)
            ->select(['id', 'leave_type', 'starts_on', 'ends_on', 'requested_minutes', 'balance_snapshot_minutes', 'status', 'decided_at'])
            ->orderByDesc('starts_on')->limit(100)->get();
        $benefits = DB::table('employee_benefit_enrollments')->where('tenant_id', $tenant)->where('employee_id', $employee->id)
            ->select(['id', 'benefit_code', 'starts_on', 'ends_on', 'employer_minor', 'employee_minor', 'currency', 'status'])
            ->orderByDesc('starts_on')->limit(100)->get();
        $payslips = DB::table('payroll_entries as entries')->join('payroll_runs as runs', 'runs.id', '=', 'entries.payroll_run_id')
            ->join('payroll_periods as periods', 'periods.id', '=', 'runs.payroll_period_id')
            ->where('entries.tenant_id', $tenant)->where('entries.employee_id', $employee->id)
            ->where('runs.tenant_id', $tenant)->where('runs.institution_id', $institution)->where('runs.status', 'approved')
            ->where('periods.tenant_id', $tenant)
            ->select(['entries.id', 'periods.period_key', 'periods.currency', 'entries.gross_minor', 'entries.deduction_minor', 'entries.net_minor', 'runs.approved_at'])
            ->orderByDesc('periods.ends_on')->limit(24)->get();
        return response()->json(['data' => ['type' => 'staff_self_service', 'id' => $employee->id, 'attributes' => [
            'profile' => $employee, 'attendance' => $attendance, 'leave_requests' => $leave, 'benefits' => $benefits, 'payslips' => $payslips,
        ]]])->header('Cache-Control', 'private, no-store');
    }
}