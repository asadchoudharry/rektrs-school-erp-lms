<?php

namespace App\Http\Controllers\Api\V1\Cafeteria;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Cafeteria\Actions\PlaceCafeteriaOrder;
use App\Domain\Cafeteria\Actions\RecordFoodService;
use App\Domain\Cafeteria\Models\CafeteriaOrder;
use App\Domain\Finance\Actions\PostFamilyInvoice;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class CafeteriaOrderController extends Controller
{
    public function options(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('cafeteria.orders.create');

        $context = app(TenantContext::class);
        $tenantId = $context->tenantId();
        $institutionId = $context->institutionId();
        $campusId = $context->campusId();
        $academicSessionId = $context->academicSessionId();
        abort_unless(is_string($institutionId) && is_string($campusId) && is_string($academicSessionId), 422);

        $periodKey = DB::table('academic_sessions')
            ->where('tenant_id', $tenantId)
            ->where('institution_id', $institutionId)
            ->where('campus_id', $campusId)
            ->where('id', $academicSessionId)
            ->where('status', 'active')
            ->value('code');
        abort_unless(is_string($periodKey) && preg_match('/^[0-9A-Z_.-]{4,24}$/D', $periodKey) === 1, 422);

        $currency = DB::table('tenants')->where('id', $tenantId)->value('currency');
        abort_unless(is_string($currency) && preg_match('/^[A-Z]{3}$/D', $currency) === 1, 422);

        $menus = DB::table('cafeteria_menus')
            ->where('tenant_id', $tenantId)->where('institution_id', $institutionId)
            ->where('campus_id', $campusId)->where('status', 'active')
            ->orderBy('name')->get(['id', 'name', 'description', 'status']);
        $items = DB::table('cafeteria_menu_items')
            ->where('tenant_id', $tenantId)->where('institution_id', $institutionId)
            ->where('campus_id', $campusId)->where('currency', $currency)->where('status', 'active')
            ->orderBy('name')->get(['id', 'menu_id', 'name', 'description', 'price_minor', 'currency', 'status']);

        $students = DB::table('students')
            ->join('enrollments', function ($join) use ($tenantId, $campusId, $academicSessionId): void {
                $join->on('enrollments.student_id', '=', 'students.id')
                    ->where('enrollments.tenant_id', $tenantId)
                    ->where('enrollments.campus_id', $campusId)
                    ->where('enrollments.academic_session_id', $academicSessionId)
                    ->where('enrollments.status', 'active')
                    ->whereNull('enrollments.ended_on');
            })
            ->join('family_accounts as accounts', function ($join) use ($tenantId, $currency): void {
                $join->on('accounts.institution_id', '=', 'students.institution_id')
                    ->on('accounts.household_id', '=', 'students.household_id')
                    ->where('accounts.tenant_id', $tenantId)
                    ->where('accounts.status', 'active')
                    ->where('accounts.currency', $currency);
            })
            ->where('students.tenant_id', $tenantId)
            ->where('students.institution_id', $institutionId)
            ->where('students.status', 'active')
            ->whereNotNull('students.household_id')
            ->distinct()
            ->orderBy('students.student_number')
            ->limit(200)
            ->get(['students.id', 'students.student_number', 'students.given_name', 'students.family_name']);

        return response()->json([
            'data' => [
                'period_key' => $periodKey,
                'currency' => $currency,
                'menus' => $menus,
                'items' => $items,
                'students' => $students,
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('cafeteria.orders.read');
        $context = app(TenantContext::class);
        abort_unless(is_string($context->institutionId()) && is_string($context->campusId()), 422);

        $orders = CafeteriaOrder::query()
            ->where('institution_id', $context->institutionId())
            ->where('campus_id', $context->campusId())
            ->with(['lines', 'serviceEvents', 'student:id,student_number,given_name,family_name'])
            ->orderByDesc('created_at')
            ->paginate(min(100, max(1, (int) $request->query('per_page', 25))));

        return response()->json($orders);
    }

    public function show(Request $request, string $order): JsonResponse
    {
        Gate::forUser($request->user())->authorize('cafeteria.orders.read');

        return response()->json(['data' => $this->scoped($order)->load([
            'lines', 'serviceEvents', 'student:id,student_number,given_name,family_name',
        ])]);
    }

    public function store(Request $request, PlaceCafeteriaOrder $place, PostFamilyInvoice $invoices): JsonResponse
    {
        $key = $request->header('Idempotency-Key');
        abort_unless(is_string($key) && strlen($key) >= 16 && strlen($key) <= 180, Response::HTTP_BAD_REQUEST);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $result = $place->handle($actor, $request->all(), $key, $invoices);

        return response()->json([
            'data' => $result['order'],
            'meta' => ['replayed' => $result['replayed']],
        ], $result['replayed'] ? 200 : 201);
    }

    public function serve(Request $request, string $order, RecordFoodService $service): JsonResponse
    {
        $key = $request->header('Idempotency-Key');
        abort_unless(is_string($key) && strlen($key) >= 16 && strlen($key) <= 180, Response::HTTP_BAD_REQUEST);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $result = $service->serve($actor, $this->scoped($order), $key);

        return response()->json([
            'data' => $result['event'],
            'meta' => ['replayed' => $result['replayed']],
        ], $result['replayed'] ? 200 : 201);
    }

    private function scoped(string $id): CafeteriaOrder
    {
        $context = app(TenantContext::class);
        abort_unless(is_string($context->institutionId()) && is_string($context->campusId()), 422);

        return CafeteriaOrder::query()
            ->where('institution_id', $context->institutionId())
            ->where('campus_id', $context->campusId())
            ->findOrFail($id);
    }
}
