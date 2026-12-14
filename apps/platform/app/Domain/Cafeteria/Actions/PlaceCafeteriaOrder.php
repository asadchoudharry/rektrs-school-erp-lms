<?php

namespace App\Domain\Cafeteria\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Cafeteria\Models\CafeteriaOrder;
use App\Domain\Cafeteria\Models\Menu;
use App\Domain\Cafeteria\Models\MenuItem;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Finance\Actions\PostFamilyInvoice;
use App\Domain\Finance\Models\FamilyAccount;
use App\Domain\Sis\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PlaceCafeteriaOrder
{
    /** @param array<string, mixed> $input
     *  @return array{order: CafeteriaOrder, replayed: bool}
     */
    public function handle(User $actor, array $input, string $key, PostFamilyInvoice $invoices): array
    {
        Gate::forUser($actor)->authorize('cafeteria.orders.create');

        if (strlen($key) < 16 || strlen($key) > 180) {
            throw ValidationException::withMessages(['idempotency_key' => 'A valid idempotency key is required.']);
        }

        $context = app(TenantContext::class);
        $scope = [
            'tenant_id' => $context->tenantId(),
            'institution_id' => $context->institutionId(),
            'campus_id' => $context->campusId(),
        ];
        $academicSessionId = $context->academicSessionId();

        if (! is_string($scope['institution_id']) || ! is_string($scope['campus_id']) || ! is_string($academicSessionId)) {
            throw ValidationException::withMessages(['context' => 'Institution, campus and academic session context are required.']);
        }

        $data = validator($input, [
            'student_id' => ['required', 'uuid'],
            'menu_id' => ['required', 'uuid'],
            'number_sequence_id' => ['prohibited'],
            'period_key' => ['required', 'regex:/^[0-9A-Z_.-]{4,24}$/'],
            'issued_on' => ['required', 'date_format:Y-m-d'],
            'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:issued_on'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.menu_item_id' => ['required', 'uuid', 'distinct:strict'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'tenant_id' => ['prohibited'],
            'institution_id' => ['prohibited'],
            'campus_id' => ['prohibited'],
            'family_account_id' => ['prohibited'],
            'finance_document_id' => ['prohibited'],
            'total_minor' => ['prohibited'],
            'currency' => ['prohibited'],
        ])->validate();

        usort($data['items'], fn (array $a, array $b): int => strcmp($a['menu_item_id'], $b['menu_item_id']));
        $requestHash = hash('sha256', implode('|', [
            'cafeteria.order.place',
            $scope['tenant_id'],
            $scope['institution_id'],
            $scope['campus_id'],
            $key,
        ]));
        $fingerprint = hash('sha256', json_encode([
            'scope' => $scope,
            'actor' => (string) $actor->getKey(),
            'input' => $data,
        ], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $invoices, $scope, $academicSessionId, $data, $requestHash, $fingerprint): array {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['cafeteria-order:'.$requestHash]);

            $existing = CafeteriaOrder::query()
                ->where('institution_id', $scope['institution_id'])
                ->where('campus_id', $scope['campus_id'])
                ->where('request_key_hash', $requestHash)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if (! hash_equals($existing->request_fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'Order replay payload differs.']);
                }

                return ['order' => $existing->load('lines', 'serviceEvents', 'student'), 'replayed' => true];
            }

            $periodKey = DB::table('academic_sessions')
                ->where('tenant_id', $scope['tenant_id'])
                ->where('institution_id', $scope['institution_id'])
                ->where('campus_id', $scope['campus_id'])
                ->where('id', $academicSessionId)
                ->where('status', 'active')
                ->value('code');

            if (! is_string($periodKey) || $data['period_key'] !== $periodKey) {
                throw ValidationException::withMessages(['period_key' => 'Use the selected active campus academic session.']);
            }

            $menu = Menu::query()
                ->where('institution_id', $scope['institution_id'])
                ->where('campus_id', $scope['campus_id'])
                ->where('status', 'active')
                ->lockForUpdate()
                ->find($data['menu_id']);

            if ($menu === null) {
                throw ValidationException::withMessages(['menu_id' => 'Select an active campus menu.']);
            }

            $student = Student::query()
                ->where('institution_id', $scope['institution_id'])
                ->where('status', 'active')
                ->whereHas('enrollments', function ($query) use ($scope, $academicSessionId): void {
                    $query->where('tenant_id', $scope['tenant_id'])
                        ->where('campus_id', $scope['campus_id'])
                        ->where('academic_session_id', $academicSessionId)
                        ->where('status', 'active')
                        ->whereNull('ended_on');
                })
                ->lockForUpdate()
                ->find($data['student_id']);

            if ($student === null || ! is_string($student->household_id)) {
                throw ValidationException::withMessages([
                    'student_id' => 'Select an active student enrolled in this campus session with a family account.',
                ]);
            }

            $currency = DB::table('tenants')->where('id', $scope['tenant_id'])->value('currency');
            if (! is_string($currency) || preg_match('/^[A-Z]{3}$/D', $currency) !== 1) {
                throw ValidationException::withMessages(['currency' => 'Tenant finance currency is not configured.']);
            }

            $account = FamilyAccount::query()
                ->where('institution_id', $scope['institution_id'])
                ->where('household_id', $student->household_id)
                ->where('currency', $currency)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if ($account === null) {
                throw ValidationException::withMessages(['family_account' => 'No active family finance account exists for this student.']);
            }

            $items = MenuItem::query()
                ->where('institution_id', $scope['institution_id'])
                ->where('campus_id', $scope['campus_id'])
                ->where('menu_id', $menu->getKey())
                ->where('status', 'active')
                ->where('currency', $currency)
                ->whereIn('id', array_column($data['items'], 'menu_item_id'))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($items->count() !== count($data['items'])) {
                throw ValidationException::withMessages([
                    'items' => 'Every item must be active, use tenant currency and belong to the selected menu.',
                ]);
            }

            $lines = [];
            $snapshots = [];
            $total = 0;

            foreach ($data['items'] as $selection) {
                $item = $items->get($selection['menu_item_id']);
                $quantity = (int) $selection['quantity'];
                $unitPrice = (int) $item->price_minor;

                if ($unitPrice > 0 && $quantity > intdiv(PHP_INT_MAX, $unitPrice)) {
                    throw ValidationException::withMessages(['items' => 'Order total overflow.']);
                }

                $lineTotal = $unitPrice * $quantity;
                if ($total > PHP_INT_MAX - $lineTotal) {
                    throw ValidationException::withMessages(['items' => 'Order total overflow.']);
                }
                $total += $lineTotal;

                $snapshots[] = [
                    'menu_item_id' => $item->getKey(),
                    'item_name' => $item->name,
                    'quantity' => $quantity,
                    'unit_price_minor' => $unitPrice,
                    'line_total_minor' => $lineTotal,
                ];
                $lines[] = [
                    'line_code' => 'CAF-'.str_pad((string) (count($lines) + 1), 3, '0', STR_PAD_LEFT),
                    'description' => 'Cafeteria: '.$item->name,
                    'quantity_scaled' => $quantity * 100,
                    'unit_amount_minor' => $unitPrice,
                ];
            }

            if ($total <= 0) {
                throw ValidationException::withMessages(['items' => 'Order total must be positive.']);
            }

            $sequences = DB::table('tenant_number_sequences')
                ->where('tenant_id', $scope['tenant_id'])
                ->where('sequence_code', 'FINANCE_INVOICE')
                ->where('scope_type', 'institution')
                ->where('scope_id', $scope['institution_id'])
                ->where('status', 'active')
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            if ($sequences->count() !== 1) {
                throw ValidationException::withMessages([
                    'finance_sequence' => 'Exactly one active institution invoice sequence must be configured.',
                ]);
            }

            $invoice = $invoices->handle($actor, $account, [
                'student_id' => $student->getKey(),
                'number_sequence_id' => (string) $sequences->first()->id,
                'period_key' => $periodKey,
                'currency' => $currency,
                'issued_on' => $data['issued_on'],
                'due_on' => $data['due_on'],
                'lines' => $lines,
            ], 'cafeteria:'.$requestHash);

            $order = CafeteriaOrder::query()->create([
                'id' => (string) Str::uuid7(),
                ...$scope,
                'student_id' => $student->getKey(),
                'family_account_id' => $account->getKey(),
                'menu_id' => $menu->getKey(),
                'finance_document_id' => $invoice['document']->getKey(),
                'currency' => $currency,
                'total_minor' => $total,
                'status' => 'placed',
                'request_key_hash' => $requestHash,
                'request_fingerprint' => $fingerprint,
                'created_by' => $actor->getKey(),
            ]);

            foreach ($snapshots as $snapshot) {
                $order->lines()->create($snapshot);
            }

            AuditEvent::query()->create([
                'tenant_id' => $scope['tenant_id'],
                'actor_id' => $actor->getKey(),
                'action' => 'cafeteria.order.placed',
                'aggregate_type' => 'cafeteria_order',
                'aggregate_id' => $order->getKey(),
                'after' => [
                    'finance_document_id' => $invoice['document']->getKey(),
                    'total_minor' => $total,
                    'currency' => $currency,
                ],
                'metadata' => ['request_key_hash' => $requestHash],
                'occurred_at' => now(),
            ]);

            return ['order' => $order->load('lines', 'serviceEvents', 'student'), 'replayed' => false];
        }, attempts: 3);
    }
}
