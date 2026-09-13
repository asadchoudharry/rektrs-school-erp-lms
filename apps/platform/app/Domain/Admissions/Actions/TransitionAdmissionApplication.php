<?php

namespace App\Domain\Admissions\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Admissions\Models\AdmissionApplication;
use App\Domain\Admissions\Models\AdmissionApplicationEvent;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class TransitionAdmissionApplication
{
    private const TRANSITIONS = [
        'submitted' => ['under_review', 'withdrawn'],
        'under_review' => ['interview', 'waitlisted', 'offered', 'rejected'],
        'interview' => ['waitlisted', 'offered', 'rejected'],
        'waitlisted' => ['offered', 'rejected'],
        'offered' => ['accepted', 'expired'],
        'accepted' => [],
    ];

    /** @param array<string, mixed> $input */
    public function handle(User $actor, AdmissionApplication $application, array $input): AdmissionApplication
    {
        Gate::forUser($actor)->authorize('admissions.applications.decide');

        $context = app(TenantContext::class);
        $requestChecksum = $this->requestChecksum([
            'tenant_id' => $context->tenantId(),
            'application_id' => (string) $application->getKey(),
            'actor_id' => (string) $actor->getKey(),
            'input' => $input,
        ]);

        return DB::transaction(function () use ($actor, $application, $context, $input, $requestChecksum): AdmissionApplication {
            $locked = AdmissionApplication::query()->lockForUpdate()->findOrFail($application->getKey());
            $target = $input['status'];

            if ($locked->status === $target) {
                $receipt = AuditEvent::query()
                    ->where('tenant_id', $context->tenantId())
                    ->where('action', 'admission.application.transitioned')
                    ->where('aggregate_type', 'admission_application')
                    ->where('aggregate_id', $locked->getKey())
                    ->where('actor_id', $actor->getKey())
                    ->where('after->status', $target)
                    ->orderByDesc('occurred_at')
                    ->first();
                $metadata = $receipt?->getAttribute('metadata');
                $after = $receipt?->getAttribute('after');
                $recordedChecksum = is_array($metadata)
                    ? ($metadata['request_checksum'] ?? null)
                    : null;
                $recordedStatus = is_array($after)
                    ? ($after['status'] ?? null)
                    : null;

                if (! is_string($recordedChecksum)
                    || ! hash_equals($recordedChecksum, $requestChecksum)
                    || $recordedStatus !== $target) {
                    throw ValidationException::withMessages([
                        'status' => 'Admission transition replay does not match the original decision evidence or actor.',
                    ]);
                }

                return $locked->refresh();
            }

            if (! in_array($target, self::TRANSITIONS[$locked->status] ?? [], true)) {
                throw ValidationException::withMessages([
                    'status' => "Application cannot move from {$locked->status} to {$target}.",
                ]);
            }

            if (
                in_array($target, ['offered', 'rejected', 'accepted'], true)
                && (string) $locked->submitted_by === (string) $actor->getKey()
            ) {
                throw ValidationException::withMessages([
                    'actor' => 'Maker-checker control requires a different admissions decision maker.',
                ]);
            }

            $from = $locked->status;
            $locked->forceFill([
                'status' => $target,
                'score_basis_points' => $input['score_basis_points'] ?? $locked->score_basis_points,
                'decided_at' => in_array($target, ['offered', 'rejected', 'accepted'], true) ? now() : null,
                'decided_by' => in_array($target, ['offered', 'rejected', 'accepted'], true)
                    ? $actor->getKey()
                    : null,
            ])->save();

            AdmissionApplicationEvent::query()->create([
                'admission_application_id' => $locked->getKey(),
                'from_status' => $from,
                'to_status' => $target,
                'reason' => $input['reason'] ?? null,
                'evidence' => $input['evidence'] ?? null,
                'actor_id' => $actor->getKey(),
                'occurred_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'admission.application.transitioned',
                'aggregate_type' => 'admission_application',
                'aggregate_id' => $locked->getKey(),
                'before' => ['status' => $from],
                'after' => ['status' => $target],
                'metadata' => [
                    'maker_checker_enforced' => true,
                    'request_checksum' => $requestChecksum,
                ],
                'occurred_at' => now(),
            ]);

            return $locked->refresh();
        }, attempts: 3);
    }

    /** @param array<string, mixed> $payload */
    private function requestChecksum(array $payload): string
    {
        return hash('sha256', json_encode(
            $this->canonicalize($payload),
            JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION,
        ));
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
        }

        ksort($value, SORT_STRING);
        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }

        return $value;
    }
}
