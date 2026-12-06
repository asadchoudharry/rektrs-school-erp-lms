<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Finance\Actions\PostFamilyInvoice;
use App\Domain\Finance\Actions\RecordFamilyPayment;
use App\Domain\Finance\Models\FamilyAccount;
use App\Domain\Finance\Models\FeePlan;
use App\Domain\Finance\Models\FeePlanLine;
use App\Domain\Finance\Models\FinanceDocument;
use App\Domain\Finance\Models\FinancePayment;
use App\Domain\Operations\Models\HostelAllocation;
use App\Domain\Operations\Models\HostelFeeCharge;
use App\Domain\Operations\Models\HostelFeePayment;
use App\Domain\Operations\Models\HostelFeeSchedule;
use App\Domain\Operations\Models\HostelRoom;
use App\Domain\Sis\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ManageHostelFees
{
    /** @return array{tenant_id: string, institution_id: string, campus_id: string} */
    private function scope(): array
    {
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId();
        $campusId = $context->campusId();
        abort_unless(
            is_string($institutionId) && is_string($campusId),
            422,
            'School context is required.',
        );

        return [
            'tenant_id' => $context->tenantId(),
            'institution_id' => $institutionId,
            'campus_id' => $campusId,
        ];
    }

    /** @return Builder<HostelFeeSchedule> */
    public function schedules(User $actor): Builder
    {
        Gate::forUser($actor)->authorize('operations.hostel.fees.read');

        return HostelFeeSchedule::query()->where($this->scope());
    }

    public function configure(User $actor, string $hostelCode, string $feePlanId): HostelFeeSchedule
    {
        Gate::forUser($actor)->authorize('operations.hostel.fees.manage');
        $s = $this->scope();

        return DB::transaction(function () use ($actor, $feePlanId, $hostelCode, $s): HostelFeeSchedule {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', [$s['tenant_id'].':hostel-fee-schedule:'.$s['campus_id'].':'.$hostelCode]);
            $plan = FeePlan::query()->where('institution_id', $s['institution_id'])->where(fn ($q) => $q->whereNull('campus_id')->orWhere('campus_id', $s['campus_id']))->where('status', 'published')->lockForUpdate()->findOrFail($feePlanId);
            if (! FeePlanLine::query()->where('fee_plan_id', $plan->getKey())->where('optional', false)->exists()) {
                throw ValidationException::withMessages(['fee_plan_id' => 'A published plan with mandatory lines is required.']);
            }
            if (! HostelRoom::query()->where($s)->where('hostel_code', $hostelCode)->exists()) {
                throw ValidationException::withMessages(['hostel_code' => 'Select a configured hostel.']);
            }
            $schedule = HostelFeeSchedule::query()->updateOrCreate([...$s, 'hostel_code' => $hostelCode], ['fee_plan_id' => $plan->getKey(), 'status' => 'active', 'created_by' => $actor->getKey()]);
            AuditEvent::query()->create(['tenant_id' => $s['tenant_id'], 'actor_id' => $actor->getKey(), 'action' => 'operations.hostel.fee_schedule.configured', 'aggregate_type' => 'hostel_fee_schedule', 'aggregate_id' => $schedule->getKey(), 'after' => ['hostel_code' => $hostelCode, 'fee_plan_id' => $plan->getKey()], 'metadata' => [], 'occurred_at' => now()]);

            return $schedule;
        }, attempts: 3);
    }

    /** @return array{charge: HostelFeeCharge, replayed: bool} */
    public function bill(
        User $actor,
        string $allocationId,
        string $period,
        string $issued,
        string $due,
        string $sequence,
        string $key,
        PostFamilyInvoice $post,
    ): array {
        Gate::forUser($actor)->authorize('operations.hostel.fees.bill');
        Gate::forUser($actor)->authorize('finance.invoices.post');
        $s = $this->scope();
        $fingerprint = hash('sha256', json_encode([$s, $allocationId, $period, $issued, $due, $sequence, $key], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $allocationId, $period, $issued, $due, $sequence, $key, $post, $s, $fingerprint): array {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', [$s['tenant_id'].':hostel-fee-charge:'.$allocationId.':'.$period]);
            $existing = HostelFeeCharge::query()->where('hostel_allocation_id', $allocationId)->where('period_key', $period)->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->request_fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'Billing replay differs from original request.']);
                }

                return ['charge' => $existing, 'replayed' => true];
            }
            $allocation = HostelAllocation::query()->whereIn('hostel_room_id', HostelRoom::query()->where($s)->select('id'))->whereIn('status', ['approved', 'checked_in'])->whereNull('check_out_at')->lockForUpdate()->findOrFail($allocationId);
            $room = HostelRoom::query()->where($s)->findOrFail($allocation->hostel_room_id);
            $schedule = HostelFeeSchedule::query()->where($s)->where('hostel_code', $room->hostel_code)->where('status', 'active')->firstOrFail();
            $plan = FeePlan::query()->where('institution_id', $s['institution_id'])->where('status', 'published')->findOrFail($schedule->fee_plan_id);
            $student = Student::query()->where('institution_id', $s['institution_id'])->findOrFail($allocation->student_id);
            $account = FamilyAccount::query()->where('institution_id', $s['institution_id'])->where('household_id', $student->household_id)->where('currency', $plan->currency)->where('status', 'active')->lockForUpdate()->first();
            if (! $account) {
                throw ValidationException::withMessages(['family_account' => 'Resident requires an active family finance account in plan currency.']);
            }
            $lines = FeePlanLine::query()->where('fee_plan_id', $plan->getKey())->where('optional', false)->orderBy('fee_code')->get();
            $invoiceLines = $lines->map(fn (FeePlanLine $line): array => ['fee_plan_line_id' => $line->getKey(), 'line_code' => $line->fee_code, 'description' => $line->name, 'unit_amount_minor' => (int) $line->amount_minor])->all();
            $result = $post->handle($actor, $account, ['number_sequence_id' => $sequence, 'period_key' => $period, 'student_id' => $student->getKey(), 'currency' => $plan->currency, 'issued_on' => $issued, 'due_on' => $due, 'lines' => $invoiceLines], $key);
            $charge = HostelFeeCharge::query()->create(['hostel_allocation_id' => $allocation->getKey(), 'hostel_fee_schedule_id' => $schedule->getKey(), 'finance_document_id' => $result['document']->getKey(), 'period_key' => $period, 'request_fingerprint' => $fingerprint, 'issued_by' => $actor->getKey()]);
            AuditEvent::query()->create(['tenant_id' => $s['tenant_id'], 'actor_id' => $actor->getKey(), 'action' => 'operations.hostel.fee_invoice.issued', 'aggregate_type' => 'hostel_fee_charge', 'aggregate_id' => $charge->getKey(), 'after' => ['finance_document_id' => $charge->finance_document_id, 'period_key' => $period], 'metadata' => ['fee_plan_id' => $plan->getKey()], 'occurred_at' => now()]);

            return ['charge' => $charge, 'replayed' => $result['replayed']];
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{payment: FinancePayment, replayed: bool}
     */
    public function collect(
        User $actor,
        string $chargeId,
        array $input,
        string $key,
        RecordFamilyPayment $payments,
    ): array {
        Gate::forUser($actor)->authorize('operations.hostel.fees.collect');
        Gate::forUser($actor)->authorize('finance.payments.collect');
        $s = $this->scope();
        $keyHash = hash('sha256', $s['tenant_id'].'|hostel-fee-payment|'.$chargeId.'|'.$key);
        $fp = hash('sha256', json_encode([$s, $chargeId, $input], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $chargeId, $input, $key, $keyHash, $fp, $payments, $s): array {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', [$s['tenant_id'].':hostel-fee-payment:'.$keyHash]);
            $existing = HostelFeePayment::query()->where('request_key_hash', $keyHash)->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->request_fingerprint, $fp) || $existing->hostel_fee_charge_id !== $chargeId) {
                    throw ValidationException::withMessages(['idempotency_key' => 'Payment replay differs from original request.']);
                }

                return ['payment' => FinancePayment::query()->findOrFail($existing->finance_payment_id), 'replayed' => true];
            }
            $charge = HostelFeeCharge::query()->where('tenant_id', $s['tenant_id'])->lockForUpdate()->findOrFail($chargeId);
            if ($input['period_key'] !== $charge->period_key) {
                throw ValidationException::withMessages(['period_key' => 'Collection period must match the hostel charge period.']);
            }

            $doc = FinanceDocument::query()->where('institution_id', $s['institution_id'])->findOrFail($charge->finance_document_id);
            if ((int) $input['amount_minor'] > (int) $doc->open_minor) {
                throw ValidationException::withMessages(['amount_minor' => 'Collection exceeds invoice outstanding balance.']);
            }
            $account = FamilyAccount::query()->where('institution_id', $s['institution_id'])->findOrFail($doc->family_account_id);
            $result = $payments->handle($actor, $account, [...$input, 'allocations' => [['finance_document_id' => $doc->getKey(), 'amount_minor' => (int) $input['amount_minor']]]], $key);
            HostelFeePayment::query()->create(['hostel_fee_charge_id' => $charge->getKey(), 'finance_payment_id' => $result['payment']->getKey(), 'request_key_hash' => $keyHash, 'request_fingerprint' => $fp, 'recorded_by' => $actor->getKey(), 'created_at' => now()]);
            AuditEvent::query()->create(['tenant_id' => $s['tenant_id'], 'actor_id' => $actor->getKey(), 'action' => 'operations.hostel.fee_payment.collected', 'aggregate_type' => 'hostel_fee_charge', 'aggregate_id' => $charge->getKey(), 'after' => ['finance_payment_id' => $result['payment']->getKey(), 'amount_minor' => $input['amount_minor']], 'metadata' => [], 'occurred_at' => now()]);

            return ['payment' => $result['payment'], 'replayed' => $result['replayed']];
        }, attempts: 3);
    }
}
