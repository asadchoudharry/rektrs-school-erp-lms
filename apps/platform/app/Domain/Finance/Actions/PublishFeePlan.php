<?php

namespace App\Domain\Finance\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Finance\Models\FeePlan;
use App\Domain\Finance\Models\FeePlanLine;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class PublishFeePlan
{
    /** @param array<string, mixed> $input */
    public function handle(User $actor, array $input): FeePlan
    {
        Gate::forUser($actor)->authorize('finance.fee_plans.publish');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);
        $sessionId = $context->academicSessionId()
            ?? throw ValidationException::withMessages(['context' => 'Academic session context is required.']);

        return DB::transaction(function () use ($actor, $context, $input, $institutionId, $sessionId): FeePlan {
            $lines = $this->validatedLines($input);
            $lineTotal = 0;
            foreach ($lines as $line) {
                $amount = (int) ($line['amount_minor'] ?? 0);
                if ($amount <= 0 || $amount > PHP_INT_MAX - $lineTotal) {
                    throw ValidationException::withMessages([
                        'lines' => 'Fee-plan line totals must be positive and remain inside the integer arithmetic boundary.',
                    ]);
                }
                $lineTotal += $amount;
            }
            if ($lineTotal <= 0) {
                throw ValidationException::withMessages(['lines' => 'A fee plan must have a positive total.']);
            }

            $version = (int) ($input['version'] ?? 1);
            $operation = (string) $input['operation'];
            $inputFingerprint = $this->inputFingerprint($input);
            $this->lockPlanIdentity($context->tenantId(), (string) $input['code'], $version);
            $plan = FeePlan::query()
                ->where('code', $input['code'])
                ->where('version', $version)
                ->lockForUpdate()
                ->first();

            if ($operation === 'stage') {
                if ($plan !== null) {
                    $plan->load('lines');
                    $receipt = AuditEvent::query()
                        ->where('tenant_id', $context->tenantId())
                        ->where('action', 'finance.fee_plan.staged')
                        ->where('aggregate_type', 'fee_plan')
                        ->where('aggregate_id', $plan->getKey())
                        ->where('actor_id', $actor->getKey())
                        ->orderByDesc('occurred_at')
                        ->first();
                    $metadata = $receipt?->getAttribute('metadata');
                    $recordedFingerprint = is_array($metadata)
                        ? ($metadata['payload_fingerprint'] ?? null)
                        : null;

                    if (is_string($recordedFingerprint)
                        && hash_equals($recordedFingerprint, $inputFingerprint)
                        && hash_equals($this->planFingerprint($plan), $inputFingerprint)
                        && (string) $plan->created_by === (string) $actor->getKey()) {
                        return $plan;
                    }

                    throw ValidationException::withMessages([
                        'plan' => 'Fee-plan stage replay does not match the original payload or maker.',
                    ]);
                }

                $plan = FeePlan::query()->create([
                    'institution_id' => $institutionId,
                    'campus_id' => $context->campusId(),
                    'academic_session_id' => $sessionId,
                    'academic_class_id' => $input['academic_class_id'] ?? null,
                    'name' => $input['name'],
                    'code' => $input['code'],
                    'currency' => strtoupper($input['currency']),
                    'billing_frequency' => $input['billing_frequency'],
                    'status' => 'draft',
                    'version' => $version,
                    'created_by' => $actor->getKey(),
                ]);

                foreach ($lines as $line) {
                    FeePlanLine::query()->create([
                        'fee_plan_id' => $plan->getKey(),
                        'fee_code' => $line['fee_code'],
                        'name' => $line['name'],
                        'amount_minor' => $line['amount_minor'],
                        'due_on' => $line['due_on'] ?? null,
                        'refundable' => $line['refundable'] ?? false,
                        'optional' => $line['optional'] ?? false,
                        'tax_profile' => $line['tax_profile'] ?? null,
                    ]);
                }

                AuditEvent::query()->create([
                    'tenant_id' => $context->tenantId(),
                    'actor_id' => $actor->getKey(),
                    'action' => 'finance.fee_plan.staged',
                    'aggregate_type' => 'fee_plan',
                    'aggregate_id' => $plan->getKey(),
                    'after' => [
                        'currency' => $plan->currency,
                        'line_count' => count($lines),
                        'total_minor' => $lineTotal,
                    ],
                    'metadata' => [
                        'maker_checker_state' => 'awaiting_independent_publisher',
                        'payload_fingerprint' => $inputFingerprint,
                    ],
                    'occurred_at' => now(),
                ]);

                return $plan->load('lines');
            }

            if ($plan === null) {
                throw ValidationException::withMessages([
                    'plan' => 'The exact fee-plan version must be staged before independent publication.',
                ]);
            }

            $plan->load('lines');

            if ($plan->status === 'published') {
                $receipt = AuditEvent::query()
                    ->where('tenant_id', $context->tenantId())
                    ->where('action', 'finance.fee_plan.published')
                    ->where('aggregate_type', 'fee_plan')
                    ->where('aggregate_id', $plan->getKey())
                    ->where('actor_id', $actor->getKey())
                    ->orderByDesc('occurred_at')
                    ->first();
                $metadata = $receipt?->getAttribute('metadata');
                $recordedFingerprint = is_array($metadata)
                    ? ($metadata['payload_fingerprint'] ?? null)
                    : null;

                if (is_string($recordedFingerprint)
                    && hash_equals($recordedFingerprint, $inputFingerprint)
                    && hash_equals($this->planFingerprint($plan), $inputFingerprint)
                    && (string) $plan->published_by === (string) $actor->getKey()) {
                    return $plan;
                }

                throw ValidationException::withMessages([
                    'plan' => 'Fee-plan publish replay does not match the original payload or publisher.',
                ]);
            }

            if ($plan->status !== 'draft') {
                throw ValidationException::withMessages([
                    'plan' => 'Only a draft fee-plan version can be published.',
                ]);
            }
            if ($plan->created_by === null || (string) $plan->created_by === (string) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'actor' => 'Maker-checker control requires a different fee-plan publisher.',
                ]);
            }

            if (! hash_equals($this->planFingerprint($plan), $inputFingerprint)) {
                throw ValidationException::withMessages([
                    'plan' => 'Published input must exactly match the independently staged fee-plan version.',
                ]);
            }

            $plan->forceFill([
                'status' => 'published',
                'published_at' => now(),
                'published_by' => $actor->getKey(),
            ])->save();

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'finance.fee_plan.published',
                'aggregate_type' => 'fee_plan',
                'aggregate_id' => $plan->getKey(),
                'after' => [
                    'currency' => $plan->currency,
                    'line_count' => count($lines),
                    'total_minor' => $lineTotal,
                ],
                'metadata' => [
                    'maker_checker_enforced' => true,
                    'prepared_by' => $plan->created_by,
                    'published_by' => $actor->getKey(),
                    'payload_fingerprint' => $inputFingerprint,
                ],
                'occurred_at' => now(),
            ]);

            return $plan;
        }, attempts: 3);
    }

    /** @param array<string, mixed> $input */
    private function inputFingerprint(array $input): string
    {
        $lines = [];
        foreach ($this->validatedLines($input) as $line) {
            $lines[] = [
                'fee_code' => (string) $line['fee_code'],
                'name' => (string) $line['name'],
                'amount_minor' => (int) $line['amount_minor'],
                'due_on' => isset($line['due_on']) ? CarbonImmutable::parse($line['due_on'])->toDateString() : null,
                'refundable' => (bool) ($line['refundable'] ?? false),
                'optional' => (bool) ($line['optional'] ?? false),
                'tax_profile' => $this->canonicalize($line['tax_profile'] ?? null),
            ];
        }
        usort($lines, fn (array $left, array $right): int => $left['fee_code'] <=> $right['fee_code']);

        return $this->fingerprint([
            'institution_id' => app(TenantContext::class)->institutionId(),
            'campus_id' => app(TenantContext::class)->campusId(),
            'academic_session_id' => app(TenantContext::class)->academicSessionId(),
            'academic_class_id' => $input['academic_class_id'] ?? null,
            'name' => (string) $input['name'],
            'code' => (string) $input['code'],
            'currency' => strtoupper((string) $input['currency']),
            'billing_frequency' => (string) $input['billing_frequency'],
            'version' => (int) ($input['version'] ?? 1),
            'lines' => $lines,
        ]);
    }

    private function lockPlanIdentity(string $tenantId, string $code, int $version): void
    {
        DB::select(
            'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
            ["{$tenantId}:{$code}:{$version}"],
        );
    }

    private function planFingerprint(FeePlan $plan): string
    {
        $lines = [];
        foreach (FeePlanLine::query()->where('fee_plan_id', $plan->getKey())->get() as $line) {
            $rawDueOn = $line->getRawOriginal('due_on');
            $lines[] = [
                'fee_code' => $line->fee_code,
                'name' => $line->name,
                'amount_minor' => (int) $line->amount_minor,
                'due_on' => $rawDueOn === null ? null : CarbonImmutable::parse((string) $rawDueOn)->toDateString(),
                'refundable' => (bool) $line->refundable,
                'optional' => (bool) $line->optional,
                'tax_profile' => $this->canonicalize($line->tax_profile),
            ];
        }
        usort($lines, fn (array $left, array $right): int => $left['fee_code'] <=> $right['fee_code']);

        return $this->fingerprint([
            'institution_id' => $plan->institution_id,
            'campus_id' => $plan->campus_id,
            'academic_session_id' => $plan->academic_session_id,
            'academic_class_id' => $plan->academic_class_id,
            'name' => $plan->name,
            'code' => $plan->code,
            'currency' => $plan->currency,
            'billing_frequency' => $plan->billing_frequency,
            'version' => (int) $plan->version,
            'lines' => $lines,
        ]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<array<string, mixed>>
     */
    private function validatedLines(array $input): array
    {
        $rawLines = $input['lines'] ?? null;
        if (! is_array($rawLines)) {
            throw ValidationException::withMessages(['lines' => 'Fee-plan lines are required.']);
        }

        $lines = [];
        foreach ($rawLines as $line) {
            if (! is_array($line)) {
                throw ValidationException::withMessages(['lines' => 'Every fee-plan line must be an object.']);
            }
            $lines[] = $line;
        }

        return $lines;
    }

    /** @param array<string, mixed> $value */
    private function fingerprint(array $value): string
    {
        return hash('sha256', json_encode($this->canonicalize($value), JSON_THROW_ON_ERROR));
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
        }

        ksort($value);

        return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
    }
}
