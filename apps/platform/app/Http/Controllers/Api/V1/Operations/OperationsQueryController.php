<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Contracts\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class OperationsQueryController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $scope = $this->scope();
        Gate::forUser($request->user())->authorize('operations.overview.read');

        $employees = $this->employees($scope);
        $items = $this->libraryItems($scope);
        $routes = $this->transportRoutes($scope);
        $rooms = $this->hostelRooms($scope);
        $stock = $this->inventoryItems($scope);
        $visits = $this->frontOfficeVisits($scope);

        return response()->json(['data' => [
            'type' => 'operations_overviews',
            'id' => $scope['institution_id'].':'.$scope['campus_id'],
            'attributes' => [
                'people' => [
                    'active_employees' => (clone $employees)->where('status', 'active')->count(),
                    'pending_leave' => DB::table('employee_leave_requests as leave')
                        ->joinSub((clone $employees)->select('id'), 'scoped_employees', 'scoped_employees.id', '=', 'leave.employee_id')
                        ->where('leave.status', 'pending')->count(),
                    'payroll_review' => $this->payrollRuns($scope)->whereIn('status', ['prepared', 'review_ready'])->count(),
                ],
                'library' => [
                    'catalog_items' => (clone $items)->count(),
                    'loans_open' => $this->libraryLoans($scope)->whereIn('loans.status', ['issued', 'overdue'])->count(),
                    'overdue' => $this->libraryLoans($scope)->whereNull('loans.returned_at')->where('loans.due_at', '<', now())->count(),
                ],
                'transport' => [
                    'active_routes' => (clone $routes)->where('routes.status', 'active')->count(),
                    'active_vehicles' => $this->transportVehicles($scope)->where('vehicles.status', 'active')->count(),
                    'assigned_riders' => $this->transportAssignments($scope)->where('assignments.status', 'active')->count(),
                ],
                'hostel' => [
                    'rooms' => (clone $rooms)->count(),
                    'active_residents' => $this->hostelAllocations($scope)->where('allocations.status', 'approved')->whereNull('allocations.check_out_at')->count(),
                    'pending_leave' => $this->hostelLeaves($scope)->where('leave.status', 'pending')->count(),
                ],
                'inventory' => [
                    'items' => (clone $stock)->count(),
                    'below_reorder' => (clone $stock)->whereColumn('quantity_on_hand', '<=', 'reorder_level')->count(),
                    'review_requisitions' => $this->procurementRequisitions($scope)->where('status', 'review_ready')->count(),
                ],
                'front_office' => [
                    'expected_today' => (clone $visits)->whereDate('expected_at', today())->where('status', 'expected')->count(),
                    'on_campus' => (clone $visits)->where('status', 'checked_in')->count(),
                    'open_tickets' => $this->serviceDeskTickets($scope)->whereIn('status', ['open', 'assigned', 'in_progress'])->count(),
                ],
                'capabilities' => $this->capabilities($request),
            ],
        ]]);
    }

    public function people(Request $request): JsonResponse
    {
        $scope = $this->scope();
        Gate::forUser($request->user())->authorize('operations.people.read');
        [$page, $perPage] = $this->pagination($request);
        $employees = $this->employees($scope);
        if ($query = trim((string) $request->query('q', ''))) {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $query).'%';
            $employees->where(fn (Builder $builder) => $builder->whereLike('display_name', $term)->orWhereLike('employee_number', $term));
        }
        $total = (clone $employees)->count();
        $employeeRows = $employees->select([
            'id', 'employee_number', 'display_name', 'department_code', 'designation_code',
            'employment_type', 'status', 'joined_on', 'ended_on',
        ])->orderBy('display_name')->offset(($page - 1) * $perPage)->limit($perPage)->get();
        $employeeIds = $employeeRows->pluck('id');
        $leave = $employeeIds->isEmpty() ? collect() : DB::table('employee_leave_requests as leave')
            ->join('employees', 'employees.id', '=', 'leave.employee_id')->whereIn('leave.employee_id', $employeeIds)
            ->select(['leave.id', 'leave.employee_id', 'employees.display_name as employee_name', 'leave.leave_type',
                'leave.starts_on', 'leave.ends_on', 'leave.requested_minutes', 'leave.balance_snapshot_minutes', 'leave.status'])
            ->orderByRaw("CASE WHEN leave.status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('leave.starts_on')->limit(100)->get();
        $benefits = $employeeIds->isEmpty() ? collect() : DB::table('employee_benefit_enrollments as benefits')
            ->whereIn('benefits.employee_id', $employeeIds)
            ->select(['id', 'employee_id', 'benefit_code', 'starts_on', 'ends_on', 'employer_minor', 'employee_minor', 'currency', 'status'])
            ->orderByDesc('starts_on')->limit(100)->get();
        $runs = $this->payrollRuns($scope)->select(['id', 'payroll_period_id', 'run_key', 'status', 'gross_minor',
            'deduction_minor', 'net_minor', 'employee_count', 'approved_at', 'created_at'])
            ->orderByDesc('created_at')->limit(24)->get();
        $runIds = $runs->pluck('id');
        $exports = $runIds->isEmpty() ? collect() : DB::table('payroll_bank_export_jobs')
            ->whereIn('payroll_run_id', $runIds)->select(['id', 'payroll_run_id', 'format', 'purpose', 'status',
                'artifact_checksum', 'artifact_size_bytes', 'expires_at', 'completed_at', 'failure_code'])
            ->orderByDesc('created_at')->limit(24)->get();

        return $this->document('operations_people_views', $scope, [
            'employees' => $employeeRows, 'leave_requests' => $leave, 'benefit_enrollments' => $benefits,
            'payroll_runs' => $runs, 'bank_exports' => $exports, 'capabilities' => $this->capabilities($request),
        ], $this->pageMeta($page, $perPage, $total));
    }

    public function library(Request $request): JsonResponse
    {
        $scope = $this->scope();
        Gate::forUser($request->user())->authorize('operations.library.read');
        [$page, $perPage] = $this->pagination($request);
        $items = $this->libraryItems($scope);
        if ($query = trim((string) $request->query('q', ''))) {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $query).'%';
            $items->where(fn (Builder $builder) => $builder->whereLike('title', $term)->orWhereLike('accession_number', $term)->orWhereLike('barcode', $term));
        }
        $total = (clone $items)->count();
        $itemRows = $items->select(['id', 'accession_number', 'barcode', 'title', 'isbn', 'shelf_code', 'status', 'replacement_cost_minor', 'library_category_id'])
            ->orderBy('title')->offset(($page - 1) * $perPage)->limit($perPage)->get();
        $loans = $this->libraryLoans($scope)->select(['loans.id', 'loans.library_item_id', 'items.title', 'items.accession_number',
            'loans.borrower_type', 'loans.borrower_id', 'loans.issued_at', 'loans.due_at', 'loans.returned_at', 'loans.status', 'loans.fine_minor'])
            ->orderByRaw("CASE WHEN loans.status IN ('issued', 'overdue') THEN 0 ELSE 1 END")->orderByDesc('loans.issued_at')->limit(100)->get();
        $reservations = DB::table('library_reservations as reservations')->joinSub($this->libraryItems($scope)->select('id'), 'scoped_items', 'scoped_items.id', '=', 'reservations.library_item_id')
            ->select(['reservations.id', 'reservations.library_item_id', 'reservations.borrower_type', 'reservations.borrower_id',
                'reservations.queue_position', 'reservations.status', 'reservations.reserved_at', 'reservations.ready_until'])
            ->orderBy('reservations.queue_position')->limit(100)->get();

        return $this->document('operations_library_views', $scope, [
            'items' => $itemRows, 'loans' => $loans, 'reservations' => $reservations,
            'capabilities' => $this->capabilities($request),
        ], $this->pageMeta($page, $perPage, $total));
    }

    public function transport(Request $request): JsonResponse
    {
        $scope = $this->scope();
        Gate::forUser($request->user())->authorize('operations.transport.read');
        $routes = $this->transportRoutes($scope)->select(['routes.id', 'routes.route_code', 'routes.name', 'routes.timezone', 'routes.capacity', 'routes.stops', 'routes.status'])->orderBy('routes.route_code')->get();
        $vehicles = $this->transportVehicles($scope)->select(['vehicles.id', 'vehicles.vehicle_code', 'vehicles.seat_capacity', 'vehicles.inspection_due_on', 'vehicles.status'])->orderBy('vehicles.vehicle_code')->get();
        $assignments = $this->transportAssignments($scope)
            ->leftJoin('students', 'students.id', '=', 'assignments.student_id')
            ->select(['assignments.id', 'assignments.transport_route_id', 'assignments.student_id', 'students.student_number',
                'students.given_name', 'students.family_name', 'assignments.pickup_stop_code', 'assignments.dropoff_stop_code',
                'assignments.starts_on', 'assignments.ends_on', 'assignments.status'])
            ->orderBy('students.given_name')->limit(250)->get();
        $maintenance = DB::table('transport_maintenance_orders as orders')
            ->joinSub($this->transportVehicles($scope)->select('vehicles.id'), 'scoped_vehicles', 'scoped_vehicles.id', '=', 'orders.transport_vehicle_id')
            ->select(['orders.id', 'orders.transport_vehicle_id', 'orders.maintenance_type', 'orders.due_on', 'orders.estimated_cost_minor', 'orders.currency', 'orders.status', 'orders.completed_at'])
            ->orderBy('orders.due_on')->limit(100)->get();
        $locations = DB::table('transport_location_events as events')
            ->joinSub($this->transportVehicles($scope)->select('vehicles.id'), 'scoped_vehicles', 'scoped_vehicles.id', '=', 'events.transport_vehicle_id')
            ->select(['events.id', 'events.transport_vehicle_id', 'events.transport_route_id', 'events.precision_meters',
                'events.speed_kph', 'events.occurred_at', 'events.retention_expires_at', 'events.status'])
            ->orderByDesc('events.occurred_at')->limit(100)->get();

        return $this->document('operations_transport_views', $scope, [
            'routes' => $routes, 'vehicles' => $vehicles, 'assignments' => $assignments,
            'maintenance_orders' => $maintenance, 'location_receipts' => $locations,
            'device_boundary' => ['mode' => 'ingestion_only', 'raw_position_disclosed' => false, 'device_reference_disclosed' => false],
            'capabilities' => $this->capabilities($request),
        ]);
    }

    public function hostel(Request $request): JsonResponse
    {
        $scope = $this->scope();
        Gate::forUser($request->user())->authorize('operations.hostel.read');
        $rooms = $this->hostelRooms($scope)->select(['rooms.id', 'rooms.hostel_code', 'rooms.room_code', 'rooms.capacity', 'rooms.resident_policy', 'rooms.status'])
            ->orderBy('rooms.hostel_code')->orderBy('rooms.room_code')->get();
        $allocations = $this->hostelAllocations($scope)->leftJoin('students', 'students.id', '=', 'allocations.student_id')
            ->select(['allocations.id', 'allocations.hostel_room_id', 'allocations.student_id', 'students.student_number',
                'students.given_name', 'students.family_name', 'allocations.bed_code', 'allocations.check_in_at', 'allocations.check_out_at', 'allocations.status'])
            ->orderByDesc('allocations.check_in_at')->limit(250)->get();
        $leave = $this->hostelLeaves($scope)->leftJoin('students', 'students.id', '=', 'allocations.student_id')
            ->select(['leave.id', 'leave.hostel_allocation_id', 'allocations.student_id', 'students.student_number',
                'students.given_name', 'students.family_name', 'leave.departs_at', 'leave.returns_at', 'leave.status', 'leave.decided_at'])
            ->orderByRaw("CASE WHEN leave.status = 'pending' THEN 0 ELSE 1 END")->orderBy('leave.departs_at')->limit(100)->get();
        $welfare = DB::table('hostel_welfare_cases as cases')->joinSub($this->hostelAllocations($scope)->select('allocations.id'), 'scoped_allocations', 'scoped_allocations.id', '=', 'cases.hostel_allocation_id')
            ->select(['cases.id', 'cases.hostel_allocation_id', 'cases.category', 'cases.severity', 'cases.status', 'cases.retention_expires_at', 'cases.closed_at'])
            ->orderByRaw("CASE WHEN cases.status = 'open' THEN 0 ELSE 1 END")->limit(100)->get();

        return $this->document('operations_hostel_views', $scope, [
            'rooms' => $rooms, 'allocations' => $allocations, 'leave_requests' => $leave,
            'welfare_queue' => $welfare, 'capabilities' => $this->capabilities($request),
        ]);
    }

    public function inventory(Request $request): JsonResponse
    {
        $scope = $this->scope();
        Gate::forUser($request->user())->authorize('operations.inventory.read');
        [$page, $perPage] = $this->pagination($request);
        $items = $this->inventoryItems($scope);
        $total = (clone $items)->count();
        $itemRows = $items->select(['id', 'item_code', 'name', 'unit_code', 'store_code', 'quantity_on_hand', 'reorder_level', 'unit_cost_minor', 'status'])
            ->orderBy('store_code')->orderBy('name')->offset(($page - 1) * $perPage)->limit($perPage)->get();
        $movements = DB::table('inventory_movements as movements')->joinSub($this->inventoryItems($scope)->select('id'), 'scoped_items', 'scoped_items.id', '=', 'movements.inventory_item_id')
            ->select(['movements.id', 'movements.inventory_item_id', 'movements.movement_type', 'movements.quantity',
                'movements.balance_after', 'movements.purpose_code', 'movements.custodian_type', 'movements.posted_at'])
            ->orderByDesc('movements.posted_at')->limit(100)->get();
        $requisitions = $this->procurementRequisitions($scope)->select(['id', 'department_code', 'total_minor', 'currency', 'purpose', 'status', 'approved_at', 'created_at'])
            ->orderByRaw("CASE WHEN status = 'review_ready' THEN 0 ELSE 1 END")->orderByDesc('created_at')->limit(100)->get();
        $assets = DB::table('fixed_assets')->where('institution_id', $scope['institution_id'])->where(fn (Builder $query) => $this->campus($query, $scope))
            ->select(['id', 'inventory_item_id', 'asset_code', 'asset_class', 'acquisition_cost_minor', 'currency', 'acquired_on', 'status'])
            ->orderBy('asset_code')->limit(100)->get();

        return $this->document('operations_inventory_views', $scope, [
            'items' => $itemRows, 'movements' => $movements, 'requisitions' => $requisitions,
            'assets' => $assets, 'capabilities' => $this->capabilities($request),
        ], $this->pageMeta($page, $perPage, $total));
    }

    public function frontOffice(Request $request): JsonResponse
    {
        $scope = $this->scope();
        Gate::forUser($request->user())->authorize('operations.front_office.read');
        $visits = $this->frontOfficeVisits($scope)->leftJoin('users as hosts', 'hosts.id', '=', 'front_office_visits.host_user_id')
            ->select(['front_office_visits.id', 'front_office_visits.purpose_code', 'front_office_visits.gate_pass_number',
                'front_office_visits.allowed_areas', 'front_office_visits.consent_basis', 'front_office_visits.status',
                'front_office_visits.expected_at', 'front_office_visits.checked_in_at', 'front_office_visits.checked_out_at',
                'front_office_visits.retention_expires_at', 'hosts.name as host_name'])
            ->orderByRaw("CASE WHEN front_office_visits.status = 'checked_in' THEN 0 WHEN front_office_visits.status = 'expected' THEN 1 ELSE 2 END")
            ->orderBy('front_office_visits.expected_at')->limit(150)->get()
            ->map(fn (object $row): array => [...((array) $row), 'allowed_areas' => $this->jsonArray($row->allowed_areas)]);
        $tickets = $this->serviceDeskTickets($scope)->select(['id', 'category', 'priority', 'status', 'assigned_to', 'due_at', 'resolved_at', 'retention_expires_at', 'created_at'])
            ->orderByRaw("CASE priority WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END")
            ->orderBy('due_at')->limit(100)->get();

        return $this->document('operations_front_office_views', $scope, [
            'visits' => $visits, 'service_tickets' => $tickets,
            'privacy_boundary' => ['visitor_identity_disclosed' => false, 'requester_identity_disclosed' => false, 'service_summary_disclosed' => false],
            'capabilities' => $this->capabilities($request),
        ]);
    }

    /** @return array{tenant_id:string,institution_id:string,campus_id:string} */
    private function scope(): array
    {
        $context = app(TenantContext::class);
        abort_unless(is_string($context->institutionId()), 422, 'Institution context is required.');
        abort_unless(is_string($context->campusId()), 422, 'Campus context is required.');

        return ['tenant_id' => $context->tenantId(), 'institution_id' => $context->institutionId(), 'campus_id' => $context->campusId()];
    }

    /** @param array<string,string> $scope */
    private function employees(array $scope): Builder
    {
        return DB::table('employees')->where('institution_id', $scope['institution_id'])->where(fn (Builder $query) => $this->campus($query, $scope));
    }

    /** @param array<string,string> $scope */
    private function payrollRuns(array $scope): Builder
    {
        return DB::table('payroll_runs')->where('institution_id', $scope['institution_id'])->where(fn (Builder $query) => $this->campus($query, $scope));
    }

    /** @param array<string,string> $scope */
    private function libraryItems(array $scope): Builder
    {
        return DB::table('library_items as items')->where('items.institution_id', $scope['institution_id'])->where(fn (Builder $query) => $query->where('items.campus_id', $scope['campus_id'])->orWhereNull('items.campus_id'));
    }

    /** @param array<string,string> $scope */
    private function libraryLoans(array $scope): Builder
    {
        return DB::table('library_loans as loans')->joinSub($this->libraryItems($scope)->select('items.id'), 'scoped_items', 'scoped_items.id', '=', 'loans.library_item_id')->join('library_items as items', 'items.id', '=', 'loans.library_item_id');
    }

    /** @param array<string,string> $scope */
    private function transportRoutes(array $scope): Builder
    {
        return DB::table('transport_routes as routes')->where('routes.institution_id', $scope['institution_id'])->where(fn (Builder $query) => $query->where('routes.campus_id', $scope['campus_id'])->orWhereNull('routes.campus_id'));
    }

    /** @param array<string,string> $scope */
    private function transportVehicles(array $scope): Builder
    {
        return DB::table('transport_vehicles as vehicles')->where('vehicles.institution_id', $scope['institution_id'])->where(fn (Builder $query) => $query->where('vehicles.campus_id', $scope['campus_id'])->orWhereNull('vehicles.campus_id'));
    }

    /** @param array<string,string> $scope */
    private function transportAssignments(array $scope): Builder
    {
        return DB::table('transport_assignments as assignments')->joinSub($this->transportRoutes($scope)->select('routes.id'), 'scoped_routes', 'scoped_routes.id', '=', 'assignments.transport_route_id');
    }

    /** @param array<string,string> $scope */
    private function hostelRooms(array $scope): Builder
    {
        return DB::table('hostel_rooms as rooms')->where('rooms.institution_id', $scope['institution_id'])->where(fn (Builder $query) => $query->where('rooms.campus_id', $scope['campus_id'])->orWhereNull('rooms.campus_id'));
    }

    /** @param array<string,string> $scope */
    private function hostelAllocations(array $scope): Builder
    {
        return DB::table('hostel_allocations as allocations')->joinSub($this->hostelRooms($scope)->select('rooms.id'), 'scoped_rooms', 'scoped_rooms.id', '=', 'allocations.hostel_room_id');
    }

    /** @param array<string,string> $scope */
    private function hostelLeaves(array $scope): Builder
    {
        return DB::table('hostel_leave_requests as leave')->joinSub($this->hostelAllocations($scope)->select('allocations.id'), 'scoped_allocations', 'scoped_allocations.id', '=', 'leave.hostel_allocation_id')->join('hostel_allocations as allocations', 'allocations.id', '=', 'leave.hostel_allocation_id');
    }

    /** @param array<string,string> $scope */
    private function inventoryItems(array $scope): Builder
    {
        return DB::table('inventory_items')->where('institution_id', $scope['institution_id'])->where(fn (Builder $query) => $this->campus($query, $scope));
    }

    /** @param array<string,string> $scope */
    private function procurementRequisitions(array $scope): Builder
    {
        return DB::table('procurement_requisitions')->where('institution_id', $scope['institution_id'])->where(fn (Builder $query) => $this->campus($query, $scope));
    }

    /** @param array<string,string> $scope */
    private function frontOfficeVisits(array $scope): Builder
    {
        return DB::table('front_office_visits')->where('institution_id', $scope['institution_id'])->where(fn (Builder $query) => $this->campus($query, $scope));
    }

    /** @param array<string,string> $scope */
    private function serviceDeskTickets(array $scope): Builder
    {
        return DB::table('service_desk_tickets')->where('institution_id', $scope['institution_id'])->where(fn (Builder $query) => $this->campus($query, $scope));
    }

    /** @param array<string,string> $scope */
    private function campus(Builder $query, array $scope): Builder
    {
        return $query->where('campus_id', $scope['campus_id'])->orWhereNull('campus_id');
    }

    /** @return array<string,bool> */
    private function capabilities(Request $request): array
    {
        return collect([
            'register_employee' => 'operations.employees.create', 'transition_employee' => 'operations.employees.transition',
            'prepare_payroll' => 'operations.payroll.prepare', 'approve_payroll' => 'operations.payroll.approve',
            'approve_leave' => 'operations.leave.decide', 'generate_bank_export' => 'operations.payroll.exports.generate',
            'issue_library_loan' => 'operations.library.issue', 'return_library_loan' => 'operations.library.return',
            'reserve_library_item' => 'operations.library.reservations.create', 'post_library_fine' => 'operations.library.fines.post',
            'record_transport_event' => 'operations.transport.events.record', 'record_transport_location' => 'operations.transport.location.record',
            'allocate_hostel_bed' => 'operations.hostel.allocate', 'approve_hostel_leave' => 'operations.hostel.leave.decide',
            'post_inventory_movement' => 'operations.inventory.movements.post',
            'create_requisition' => 'operations.procurement.requisitions.create', 'approve_requisition' => 'operations.procurement.requisitions.decide',
            'register_visit' => 'operations.front_office.visits.register', 'transition_visit' => 'operations.front_office.visits.transition',
            'create_service_ticket' => 'operations.service_desk.tickets.create',
        ])->mapWithKeys(fn (string $ability, string $key): array => [$key => Gate::forUser($request->user())->allows($ability)])->all();
    }

    /** @return array{int,int} */
    private function pagination(Request $request): array
    {
        $validated = validator($request->query(), ['page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:10', 'max:100']])->validate();

        return [(int) ($validated['page'] ?? 1), (int) ($validated['per_page'] ?? 50)];
    }

    /** @return array{page:int,per_page:int,total:int,last_page:int} */
    private function pageMeta(int $page, int $perPage, int $total): array
    {
        return ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => max(1, (int) ceil($total / $perPage))];
    }

    /**
     * @param  array<string,string>  $scope
     * @param  array<string,mixed>  $attributes
     * @param  array<string,int>|null  $meta
     */
    private function document(string $type, array $scope, array $attributes, ?array $meta = null): JsonResponse
    {
        $document = ['data' => ['type' => $type, 'id' => $scope['institution_id'].':'.$scope['campus_id'], 'attributes' => $attributes]];
        if ($meta !== null) {
            $document['meta'] = $meta;
        }

        return response()->json($document);
    }

    /** @return array<mixed> */
    private function jsonArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_string($value)) {
            return json_decode($value, true) ?: [];
        }

        return [];
    }
}
