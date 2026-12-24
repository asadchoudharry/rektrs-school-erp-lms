<?php

namespace App\Http\Controllers\Api\V1\Sis;

use App\Contracts\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class GuardianRecordsController extends Controller
{
    public function __invoke(Request $request, string $student): JsonResponse
    {
        Gate::forUser($request->user())->authorize('sis.portal.self');
        $context = app(TenantContext::class);
        $institution = $context->institutionId();
        $campus = $context->campusId();
        $session = $context->academicSessionId();
        abort_unless(is_string($institution) && is_string($campus) && is_string($session), 422);
        $input = validator($request->query(), ['page' => ['sometimes', 'integer', 'min:1', 'max:10000']])->validate();
        $page = (int) ($input['page'] ?? 1);
        $size = 25;

        // Keep the authorization predicate inside both record queries.
        $authority = DB::table('sis_portal_identities as identity')
            ->join('guardians as guardian', 'guardian.id', '=', 'identity.guardian_id')
            ->join('student_guardians as link', 'link.guardian_id', '=', 'guardian.id')
            ->join('students as learner', 'learner.id', '=', 'link.student_id')
            ->where('identity.user_id', $request->user()->getKey())
            ->where('identity.institution_id', $institution)
            ->where('identity.role_type', 'guardian')
            ->where('identity.status', 'active')
            ->where('guardian.status', 'active')
            ->where('learner.institution_id', $institution)
            ->where('learner.id', $student);
        abort_unless((clone $authority)->exists(), 404);

        $attendance = DB::table('attendance_entries as entry')
            ->join('attendance_registers as register', 'register.id', '=', 'entry.attendance_register_id')
            ->join('enrollments as enrollment', 'enrollment.id', '=', 'entry.enrollment_id')
            ->whereIn('enrollment.student_id', (clone $authority)->select('learner.id'))
            ->where('register.institution_id', $institution)
            ->where('register.campus_id', $campus)
            ->where('register.academic_session_id', $session)
            ->where('enrollment.campus_id', $campus)
            ->where('enrollment.academic_session_id', $session)
            ->where('register.scope', 'daily')
            ->where('register.status', 'submitted')
            ->select(['entry.id', 'register.attendance_on', 'entry.status', 'entry.late_minutes'])
            ->orderByDesc('register.attendance_on')->orderBy('entry.id')
            ->offset(($page - 1) * $size)->limit($size + 1)->get();

        $financialAuthority = (clone $authority)->where('link.has_financial_responsibility', true)
            ->whereColumn('guardian.household_id', 'learner.household_id');
        $financeAllowed = (clone $financialAuthority)->exists();
        $documents = DB::table('finance_documents as document')
            ->join('family_accounts as account', 'account.id', '=', 'document.family_account_id')
            ->whereIn('document.student_id', (clone $financialAuthority)->select('learner.id'))
            ->whereIn('account.household_id', (clone $financialAuthority)->select('learner.household_id'))
            ->where('document.institution_id', $institution)
            ->where('account.institution_id', $institution)
            ->where('document.campus_id', $campus)
            ->whereIn('document.status', ['open', 'partially_paid', 'paid'])
            ->where('document.document_type', 'invoice')
            ->select(['document.id', 'document.document_number', 'document.currency', 'document.total_minor',
                'document.open_minor', 'document.status', 'document.issued_on', 'document.due_on'])
            ->orderByDesc('document.issued_on')->orderBy('document.id')
            ->offset(($page - 1) * $size)->limit($size + 1)->get();

        abort_unless((clone $authority)->exists(), 404);
        $financeAllowed = $financeAllowed && (clone $financialAuthority)->exists();

        return response()->json(['data' => [
            'type' => 'guardian_student_records',
            'id' => $student,
            'attributes' => [
                'attendance' => $attendance->take($size)->values(),
                'attendance_has_more' => $attendance->count() > $size,
                'finance_allowed' => $financeAllowed,
                'invoices' => $financeAllowed ? $documents->take($size)->values() : [],
                'finance_has_more' => $financeAllowed && $documents->count() > $size,
                'page' => $page,
            ],
        ]])->header('Cache-Control', 'private, no-store');
    }
}
