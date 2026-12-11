<?php

namespace App\Domain\Communication\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Communication\Models\CommunicationCampaign;
use App\Domain\Communication\Models\CommunicationMessageTemplate;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Jobs\Communication\PlanCommunicationCampaignDeliveries;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ScheduleCommunicationCampaign
{
    /** @param array<string, mixed> $input */
    public function create(User $actor, array $input): CommunicationCampaign
    {
        Gate::forUser($actor)->authorize('communications.campaigns.create');
        $context = app(TenantContext::class);
        if (in_array('sms', $input['channels'], true)) {
            $template = CommunicationMessageTemplate::query()
                ->where('institution_id', $context->institutionId())
                ->where('template_key', $input['template_key'])
                ->where('channel', 'sms')
                ->where('status', 'published')
                ->first();
            if ($template === null || ! hash_equals((string) $template->content_checksum, (string) $input['content_checksum'])) {
                throw ValidationException::withMessages(['template_key' => 'Select a published SMS template with the matching content checksum.']);
            }
        }

        return CommunicationCampaign::query()->create([
            'institution_id' => $context->institutionId(),
            'campus_id' => $context->campusId(),
            'name' => $input['name'],
            'kind' => $input['kind'],
            'template_key' => $input['template_key'],
            'content_checksum' => $input['content_checksum'],
            'channels' => array_values(array_unique($input['channels'])),
            'audience_filters' => $input['audience_filters'] ?? [],
            'consent_basis' => $input['consent_basis'],
            'timezone' => $input['timezone'],
            'quiet_hours_start' => $input['quiet_hours_start'] ?? null,
            'quiet_hours_end' => $input['quiet_hours_end'] ?? null,
            'status' => 'draft',
            'requested_by' => $actor->getKey(),
            'scheduled_for' => $input['scheduled_for'],
        ]);
    }

    public function decide(User $actor, CommunicationCampaign $campaign, string $decision): CommunicationCampaign
    {
        Gate::forUser($actor)->authorize('communications.campaigns.approve');
        $context = app(TenantContext::class);

        return DB::transaction(function () use ($actor, $campaign, $context, $decision): CommunicationCampaign {
            $locked = CommunicationCampaign::query()->lockForUpdate()->findOrFail($campaign->getKey());
            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['campaign' => 'Only a draft campaign can be decided.']);
            }
            if ((string) $locked->requested_by === (string) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'actor' => 'Maker-checker control requires a different communication approver.',
                ]);
            }

            $status = $decision === 'approved' ? 'scheduled' : 'rejected';
            $locked->update([
                'status' => $status,
                'approved_by' => $actor->getKey(),
                'approved_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'communications.campaign.decided',
                'aggregate_type' => 'communication_campaign',
                'aggregate_id' => $locked->getKey(),
                'after' => [
                    'status' => $status,
                    'kind' => $locked->kind,
                    'channels' => $locked->channels,
                    'scheduled_for' => $locked->scheduled_for?->toIso8601String(),
                ],
                'metadata' => [
                    'consent_basis' => $locked->consent_basis,
                    'destination_policy' => 'hash_only_until_channel_delivery',
                    'content_checksum' => $locked->content_checksum,
                ],
                'occurred_at' => now(),
            ]);

            if ($status === 'scheduled') {
                PlanCommunicationCampaignDeliveries::dispatch(
                    $context->tenantId(),
                    $locked->institution_id,
                    $locked->campus_id,
                    $locked->getKey(),
                )->afterCommit();
            }

            return $locked->refresh();
        }, attempts: 3);
    }
}
