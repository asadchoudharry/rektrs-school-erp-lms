<?php

namespace App\Domain\Finance\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Finance\Models\FeeReminderCampaign;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ScheduleFeeReminderCampaign
{
    /** @param array<string, mixed> $input */
    public function create(User $actor, array $input): FeeReminderCampaign
    {
        Gate::forUser($actor)->authorize('finance.reminders.manage');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);

        return FeeReminderCampaign::query()->create([
            'institution_id' => $institutionId,
            'campus_id' => $context->campusId(),
            'name' => $input['name'],
            'channel' => $input['channel'],
            'template_key' => $input['template_key'],
            'consent_basis' => $input['consent_basis'],
            'audience_filters' => $input['audience_filters'] ?? [],
            'timezone' => $input['timezone'],
            'quiet_hours_start' => $input['quiet_hours_start'] ?? null,
            'quiet_hours_end' => $input['quiet_hours_end'] ?? null,
            'status' => 'draft',
            'requested_by' => $actor->getKey(),
            'scheduled_for' => $input['scheduled_for'],
        ]);
    }

    public function decide(User $actor, FeeReminderCampaign $campaign, string $decision): FeeReminderCampaign
    {
        Gate::forUser($actor)->authorize('finance.reminders.approve');

        return DB::transaction(function () use ($actor, $campaign, $decision): FeeReminderCampaign {
            $locked = FeeReminderCampaign::query()->lockForUpdate()->findOrFail($campaign->getKey());

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['campaign' => 'Only a draft campaign can be decided.']);
            }
            if ((string) $locked->requested_by === (string) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'actor' => 'Maker-checker control requires a different reminder approver.',
                ]);
            }

            $status = $decision === 'approved' ? 'scheduled' : 'rejected';
            $locked->update([
                'status' => $status,
                'approved_by' => $actor->getKey(),
                'approved_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $locked->tenant_id,
                'actor_id' => $actor->getKey(),
                'action' => 'finance.reminder_campaign.decided',
                'aggregate_type' => 'fee_reminder_campaign',
                'aggregate_id' => $locked->getKey(),
                'after' => [
                    'status' => $status,
                    'channel' => $locked->channel,
                    'scheduled_for' => $locked->scheduled_for?->toIso8601String(),
                ],
                'metadata' => [
                    'consent_basis' => $locked->consent_basis,
                    'destination_policy' => 'hash_only_until_delivery',
                ],
                'occurred_at' => now(),
            ]);

            return $locked->refresh();
        }, attempts: 3);
    }
}
